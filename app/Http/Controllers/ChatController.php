<?php

namespace App\Http\Controllers;

use App\Models\ChatCall;
use App\Models\ChatCallSignal;
use App\Models\ChatConversation;
use App\Models\ChatMessage;
use App\Models\ChatMessageReaction;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use App\Services\WebPushService;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ChatController
{
    public function index(Request $request)
    {
        $this->touch($request);
        $user = $request->user();

        if ($request->boolean('widget')) {
            $data = $request->validate(['conversation' => ['nullable', 'integer', 'min:1']]);
            $conversationId = isset($data['conversation']) ? (int) $data['conversation'] : null;
            if ($conversationId) {
                $this->authorizeMember($request, ChatConversation::findOrFail($conversationId));
            }

            return view('chat-notification', ['initialChatConversationId' => $conversationId]);
        }

        return view('chat', [
            'users' => $this->availableUsers($request),
            'currentChatUserId' => $user->id,
            'currentChatUserPhoto' => $user->photo_path
                ? asset('storage/' . $user->photo_path)
                : null,
        ]);
    }

    public function users(Request $request)
    {
        $this->touch($request);

        $directUnread = [];
        $directConversations = $request->user()->chatConversations()
            ->where('type', 'direct')
            ->with('users')
            ->get();

        foreach ($directConversations as $conversation) {
            $other = $conversation->users->firstWhere('id', '!=', $request->user()->id);
            if (!$other) continue;

            $pivot = $conversation->users->firstWhere('id', $request->user()->id)?->pivot;
            $directUnread[$other->id] = $conversation->messages()
                ->where('user_id', $other->id)
                ->when($pivot?->last_read_at, fn ($query, $date) => $query->where('created_at', '>', $date))
                ->count();
        }

        $currentUserId = (int) $request->user()->id;

        return response()->json($this->availableUsers($request, true)->map(fn ($user) => [
            'id' => $user->id,
            'name' => $user->name,
            'department' => $user->department?->name,
            'position' => $user->position?->name,
            'last_seen_at' => $user->last_seen_at?->toISOString(),
            'online' => (int) $user->id === $currentUserId ? true : ($user->last_seen_at?->greaterThan(now()->subMinutes(5)) ?? false),
            'is_current_user' => (int) $user->id === $currentUserId,
            'photo' => $user->photo_path ? asset('storage/'.$user->photo_path) : null,
            'unread_messages' => $directUnread[$user->id] ?? 0,
        ])->values());
    }

    public function conversations(Request $request)
    {
        $this->touch($request);

        $conversations = $request->user()->chatConversations()
            ->with(['users.department', 'users.position', 'messages' => fn ($query) => $query->latest()->limit(1)])
            ->orderByDesc('updated_at')
            ->get();

        return response()->json($conversations->map(fn ($conversation) => $this->conversationData($conversation, $request->user()))->values());
    }

    public function unread(Request $request)
    {
        $this->touch($request);

        $userId = (int) $request->user()->id;
        $unread = DB::table('chat_messages as messages')
            ->join('chat_conversation_users as readers', function ($join) use ($userId) {
                $join->on('readers.conversation_id', '=', 'messages.conversation_id')
                    ->where('readers.user_id', '=', $userId);
            })
            ->where('messages.user_id', '!=', $userId)
            ->whereNull('messages.deleted_at')
            ->where(function ($query) {
                $query->whereNull('readers.last_read_at')
                    ->orWhereColumn('messages.created_at', '>', 'readers.last_read_at');
            });

        $summary = $unread->selectRaw('COUNT(messages.id) AS unread_count, MAX(messages.id) AS latest_message_id')->first();
        // Idle polling needs no second query. When there is unread mail, resolve the
        // latest conversation by primary key instead of repeating the unread join.
        return response()->json([
            'unread' => (int) $summary->unread_count,
            'latest_conversation_id' => $summary->latest_message_id
                ? DB::table('chat_messages')->where('id', $summary->latest_message_id)->value('conversation_id') : null,
        ]);
    }

    public function create(Request $request)
    {
        $data = $request->validate([
            'user_ids' => ['required', 'array', 'min:1'],
            'user_ids.*' => ['integer', 'distinct', 'exists:users,id'],
            'title' => ['nullable', 'string', 'max:120'],
        ]);

        $user = $request->user();
        $allowed = $this->availableUsers($request)->pluck('id');
        $ids = collect($data['user_ids'])->unique()->filter(fn ($id) => $allowed->contains((int) $id))->values();
        abort_if($ids->isEmpty(), 422, 'Select at least one available user.');

        $participantIds = $ids->push($user->id)->unique()->sort()->values();
        $type = $participantIds->count() > 2 ? 'group' : 'direct';
        $conversation = null;

        if ($type === 'direct') {
            $conversation = ChatConversation::where('type', 'direct')
                ->whereHas('users', fn ($query) => $query->whereKey($user->id))
                ->whereHas('users', fn ($query) => $query->whereKey($ids->first()))
                ->withCount('users')
                ->having('users_count', 2)
                ->first();
        }

        if (!$conversation) {
            $conversation = DB::transaction(function () use ($user, $participantIds, $type, $data) {
                $conversation = ChatConversation::create([
                    'type' => $type,
                    'title' => $type === 'group' ? ($data['title'] ?? 'New Group Chat') : null,
                    'created_by' => $user->id,
                ]);

                $conversation->users()->attach($participantIds->mapWithKeys(fn ($participantId) => [
                    $participantId => ['role' => (int) $participantId === (int) $user->id && $type === 'group' ? 'owner' : 'member'],
                ])->all());

                return $conversation;
            });
        }

        return response()->json(['id' => $conversation->id]);
    }

    public function update(Request $request, ChatConversation $conversation)
    {
        $this->authorizeMember($request, $conversation);
        abort_if($conversation->type !== 'group', 422, 'Only group chats can be renamed.');
        $this->authorizeGroupManager($request, $conversation);

        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
        ]);

        $title = trim($data['title']);
        abort_if($title === '', 422, 'Enter a group name.');

        $conversation->update(['title' => $title]);
        $conversation->load(['users.department', 'users.position', 'messages' => fn ($query) => $query->latest()->limit(1)]);

        return response()->json($this->conversationData($conversation, $request->user()));
    }

    public function addMembers(Request $request, ChatConversation $conversation)
    {
        $this->authorizeMember($request, $conversation);
        abort_if($conversation->type !== 'group', 422, 'Members can only be added to group chats.');
        $this->authorizeGroupManager($request, $conversation);

        $data = $request->validate([
            'user_ids' => ['required', 'array', 'min:1'],
            'user_ids.*' => ['integer', 'distinct', 'exists:users,id'],
        ]);

        $allowed = $this->availableUsers($request)->pluck('id')->map(fn ($id) => (int) $id);
        $existing = $conversation->users()->pluck('users.id')->map(fn ($id) => (int) $id);
        $ids = collect($data['user_ids'])
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->filter(fn ($id) => $allowed->contains($id) && !$existing->contains($id))
            ->values();

        abort_if($ids->isEmpty(), 422, 'Select at least one new member.');

        $conversation->users()->attach($ids->mapWithKeys(fn ($id) => [$id => ['role' => 'member']])->all());
        $conversation->touch();
        $conversation->load(['users.department', 'users.position', 'messages' => fn ($query) => $query->latest()->limit(1)]);

        return response()->json($this->conversationData($conversation, $request->user()));
    }

    public function setAdmins(Request $request, ChatConversation $conversation)
    {
        $this->authorizeMember($request, $conversation);
        abort_if($conversation->type !== 'group', 422, 'Admins can only be assigned in group chats.');
        $this->authorizeGroupManager($request, $conversation);

        $data = $request->validate([
            'user_ids' => ['array'],
            'user_ids.*' => ['integer', 'distinct', 'exists:users,id'],
        ]);

        $adminIds = collect($data['user_ids'] ?? [])->map(fn ($id) => (int) $id)->unique();
        $ownerId = (int) $conversation->created_by;
        $memberIds = $conversation->users()->pluck('users.id')->map(fn ($id) => (int) $id);

        $memberIds
            ->filter(fn ($id) => $id !== $ownerId)
            ->each(fn ($id) => $conversation->users()->updateExistingPivot($id, ['role' => 'member']));

        $adminIds
            ->filter(fn ($id) => $id !== $ownerId && $memberIds->contains($id))
            ->each(fn ($id) => $conversation->users()->updateExistingPivot($id, ['role' => 'admin']));

        $conversation->users()->updateExistingPivot($ownerId, ['role' => 'owner']);
        $conversation->touch();
        $conversation->load(['users.department', 'users.position', 'messages' => fn ($query) => $query->latest()->limit(1)]);

        return response()->json($this->conversationData($conversation, $request->user()));
    }

    public function updatePhoto(Request $request, ChatConversation $conversation)
    {
        $this->authorizeMember($request, $conversation);
        abort_if($conversation->type !== 'group', 422, 'Only group chats can have a profile photo.');
        $this->authorizeGroupManager($request, $conversation);

        $data = $request->validate([
            'photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp,gif', 'max:4096'],
        ]);

        if ($conversation->photo_path && Storage::disk('public')->exists($conversation->photo_path)) {
            Storage::disk('public')->delete($conversation->photo_path);
        }

        $file = $data['photo'];
        $path = $file->storeAs('chat/group-photos', Str::uuid().'.'.($file->getClientOriginalExtension() ?: 'jpg'), 'public');
        $conversation->update(['photo_path' => $path]);
        $conversation->load(['users.department', 'users.position', 'messages' => fn ($query) => $query->latest()->limit(1)]);

        return response()->json($this->conversationData($conversation, $request->user()));
    }

    public function deleteMessage(Request $request, ChatMessage $message)
    {
        $conversation = $message->conversation;
        abort_unless($conversation, 404);
        $this->authorizeMember($request, $conversation);
        $data = $request->validate([
            'scope' => ['nullable', 'string', 'in:me,everyone'],
        ]);
        $scope = $data['scope'] ?? 'me';

        $canDeleteOwn = (int) $message->user_id === (int) $request->user()->id;
        $canDeleteDirectChat = $conversation->type === 'direct';
        $canModerateGroup = $conversation->type === 'group' && $this->isGroupManager($conversation, $request->user());

        if ($scope === 'everyone') {
            abort_unless($canDeleteOwn || $canDeleteDirectChat || $canModerateGroup, 403);
            $message->delete();
            $conversation->touch();

            return response()->json(['deleted' => true, 'scope' => 'everyone']);
        }

        $message->hiddenByUsers()->syncWithoutDetaching([$request->user()->id]);

        return response()->json(['deleted' => true, 'scope' => 'me']);
    }

    public function setReaction(Request $request, ChatMessage $message)
    {
        return $this->saveReaction($request, $message, true);
    }

    public function removeReaction(Request $request, ChatMessage $message)
    {
        return $this->saveReaction($request, $message, false);
    }

    private function saveReaction(Request $request, ChatMessage $message, bool $set)
    {
        return DB::transaction(function () use ($request, $message, $set) {
            $message = ChatMessage::whereKey($message->id)->lockForUpdate()->firstOrFail();
            $conversation = $message->conversation;
            abort_unless($conversation, 404);
            $this->authorizeMember($request, $conversation);
            abort_if($message->hiddenByUsers()->whereKey($request->user()->id)->exists(), 404);
            if ($set) {
                $data = $request->validate(['emoji' => ['required', 'string', Rule::in(ChatMessageReaction::EMOJIS)]]);
                $message->reactions()->updateOrCreate(['user_id' => $request->user()->id], ['emoji' => $data['emoji']]);
            } else {
                $message->reactions()->where('user_id', $request->user()->id)->delete();
            }

            return response()->json(['reactions' => $this->reactionData($message, $request->user())]);
        });
    }

    public function messages(Request $request, ChatConversation $conversation)
    {
        $this->authorizeMember($request, $conversation);
        $this->ensureCallHistoryMessages($conversation);
        $request->user()->chatConversations()->updateExistingPivot($conversation->id, ['last_read_at' => now()]);
        $conversation->load('users.department', 'users.position');
        $messages = $conversation->messages()->with(['user', 'reactions.user:id,name', 'replyTo.user:id,name', 'replyTo.hiddenByUsers:users.id'])->oldest()->limit(200)->get();
        $hiddenMessageIds = DB::table('chat_message_deletions')
            ->where('user_id', $request->user()->id)
            ->whereIn('message_id', $messages->pluck('id'))
            ->pluck('message_id')
            ->map(fn ($id) => (int) $id);

        return response()->json([
            'conversation' => $this->conversationData($conversation, $request->user()),
            'messages' => $messages
                ->reject(fn ($message) => $hiddenMessageIds->contains((int) $message->id))
                ->map(fn ($message) => $this->messageData($message, $conversation, $request->user()))
                ->values(),
        ]);
    }

    public function send(Request $request, ChatConversation $conversation)
    {
        $this->authorizeMember($request, $conversation);
        $data = $request->validate([
            'message' => ['nullable', 'string', 'max:5000'],
            'attachment' => ['nullable', 'file', 'mimes:jpg,jpeg,png,gif,webp,pdf,doc,docx,xls,xlsx,ppt,pptx,txt,zip,rar', 'max:20480'],
            'reply_to_message_id' => ['nullable', 'integer'],
        ]);
        abort_if(blank($data['message'] ?? null) && !$request->hasFile('attachment'), 422, 'Write a message or attach a file.');
        $replyTo = $this->replyTarget($request, $conversation, $data['reply_to_message_id'] ?? null);

        $file = $request->file('attachment');
        $path = $file?->storeAs('chat/attachments/'.now()->format('Y/m'), Str::uuid().'.'.($file->getClientOriginalExtension() ?: 'bin'), 'public');
        $type = $file ? (str_starts_with($file->getMimeType() ?? '', 'image/') ? 'image' : 'file') : 'text';

        $message = $conversation->messages()->create([
            'user_id' => $request->user()->id,
            'message' => trim($data['message'] ?? '') ?: ($file?->getClientOriginalName() ?? ''),
            'message_type' => $type,
            'media_path' => $path,
            'media_name' => $file?->getClientOriginalName(),
            'media_mime' => $file?->getMimeType(),
            'reply_to_message_id' => $replyTo,
        ]);

        $conversation->touch();
        $this->sendChatPush($conversation, $message);

        return response()->json($this->messageData($message->load('user'), $conversation->load('users.department', 'users.position'), $request->user()));
    }

    public function sendVoice(Request $request, ChatConversation $conversation)
    {
        $this->authorizeMember($request, $conversation);
        $data = $request->validate([
            'audio' => ['required', 'file', 'mimetypes:audio/webm,video/webm,audio/ogg,video/ogg,audio/mp3,audio/mpeg,audio/wav,audio/mp4,audio/x-m4a,video/mp4,application/octet-stream', 'max:10240'],
            'duration_seconds' => ['nullable', 'integer', 'min:1', 'max:3600'],
            'reply_to_message_id' => ['nullable', 'integer'],
        ]);
        $replyTo = $this->replyTarget($request, $conversation, $data['reply_to_message_id'] ?? null);

        $file = $data['audio'];
        $extension = $file->getClientOriginalExtension() ?: match (true) {
            str_contains($file->getMimeType() ?? '', 'ogg') => 'ogg',
            str_contains($file->getMimeType() ?? '', 'webm') => 'webm',
            str_contains($file->getMimeType() ?? '', 'mpeg') || str_contains($file->getMimeType() ?? '', 'mp3') => 'mp3',
            str_contains($file->getMimeType() ?? '', 'mp4') || str_contains($file->getMimeType() ?? '', 'm4a') => 'm4a',
            str_contains($file->getMimeType() ?? '', 'wav') => 'wav',
            default => 'webm',
        };

        $path = $file->storeAs(
            'chat/voice-notes/'.now()->format('Y/m'),
            Str::uuid().'.'.$extension,
            'public'
        );

        $message = $conversation->messages()->create([
            'user_id' => $request->user()->id,
            'message' => 'Voice message',
            'message_type' => 'voice',
            'media_path' => $path,
            'media_name' => $file->getClientOriginalName(),
            'media_mime' => $file->getMimeType(),
            'media_duration_seconds' => $data['duration_seconds'] ?? null,
            'reply_to_message_id' => $replyTo,
        ]);

        $conversation->touch();
        $this->sendChatPush($conversation, $message);

        return response()->json($this->messageData($message->load('user'), $conversation->load('users.department', 'users.position'), $request->user()));
    }

    public function download(Request $request, ChatMessage $message)
    {
        $conversation = $message->conversation;
        abort_unless($conversation, 404);
        $this->authorizeMember($request, $conversation);
        abort_unless($message->media_path && Storage::disk('public')->exists($message->media_path), 404);

        return Storage::disk('public')->download(
            $message->media_path,
            $message->media_name ?: basename($message->media_path)
        );
    }

    public function callStart(Request $request, ChatConversation $conversation)
    {
        $this->authorizeMember($request, $conversation);
        abort_if($conversation->type !== 'direct' || $conversation->users()->count() !== 2, 422, 'Voice calls currently start from a direct chat.');

        $request->validate([
            'call_type' => ['nullable', 'in:audio'],
        ]);

        $call = DB::transaction(function () use ($request, $conversation) {
            $call = ChatCall::create([
                'conversation_id' => $conversation->id,
                'created_by' => $request->user()->id,
                'call_type' => 'audio',
                'status' => 'ringing',
                'meta' => ['started_from' => 'widget'],
            ]);

            $participantIds = $conversation->users()->pluck('users.id')->values();
            foreach ($participantIds as $participantId) {
                $call->participants()->create([
                    'user_id' => $participantId,
                    'role' => $participantId === $request->user()->id ? 'caller' : 'participant',
                ]);
            }

            $call->signals()->create([
                'user_id' => $request->user()->id,
                'signal_type' => 'start',
                'payload' => ['call_type' => 'audio'],
            ]);

            $message = $this->createCallHistoryMessage($conversation, $call, 'Voice call started');
            $call->forceFill(['meta' => array_merge($call->meta ?? [], ['message_id' => $message->id])])->save();
            $conversation->touch();

            return $call;
        });

        return response()->json($this->callData($call->load(['conversation.users.department', 'conversation.users.position', 'participants.user.department', 'signals.user']), $request->user()));
    }

    public function callShow(Request $request, ChatCall $call)
    {
        $this->authorizeCallMember($request, $call);

        return response()->json($this->callData($call->load(['conversation.users.department', 'conversation.users.position', 'participants.user.department', 'signals.user']), $request->user()));
    }

    public function pendingCalls(Request $request)
    {
        $this->touch($request);

        $calls = ChatCall::query()
            ->whereIn('status', ['ringing', 'active'])
            ->whereHas('participants', fn ($query) => $query->where('user_id', $request->user()->id))
            ->with(['conversation.users.department', 'conversation.users.position', 'participants.user.department', 'signals.user'])
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (ChatCall $call) => $this->callData($call, $request->user()))
            ->values();

        return response()->json(['calls' => $calls]);
    }

    public function callSignals(Request $request, ChatCall $call)
    {
        $this->authorizeCallMember($request, $call);

        return response()->json([
            'call' => $this->callData($call->load(['conversation.users.department', 'conversation.users.position', 'participants.user.department', 'signals.user']), $request->user()),
            'signals' => $call->signals()->with('user')->oldest()->get()->map(fn ($signal) => $this->callSignalData($signal))->values(),
        ]);
    }

    public function callSignal(Request $request, ChatCall $call)
    {
        $this->authorizeCallMember($request, $call);
        $data = $request->validate([
            'signal_type' => ['required', 'string', 'in:start,offer,answer,ice,accept,reject,hangup,join,leave,mute,unmute'],
            'payload' => ['nullable', 'array'],
        ]);

        $previousStatus = $call->status;

        $signal = $call->signals()->create([
            'user_id' => $request->user()->id,
            'signal_type' => $data['signal_type'],
            'payload' => $data['payload'] ?? null,
        ]);

        if (in_array($data['signal_type'], ['accept', 'join'], true)) {
            $call->forceFill([
                'status' => 'active',
                'started_at' => $call->started_at ?? now(),
            ])->save();
            $participant = $call->participants()->where('user_id', $request->user()->id)->first();
            if ($participant) {
                $participant->forceFill([
                    'joined_at' => $participant->joined_at ?? now(),
                    'last_seen_at' => now(),
                ])->save();
            }
            $this->updateCallHistoryMessage($call, 'Voice call connected');
        }

        if ($data['signal_type'] === 'reject') {
            $call->forceFill([
                'status' => 'declined',
                'ended_at' => now(),
            ])->save();
            $call->participants()->where('user_id', $request->user()->id)->update(['left_at' => now()]);
            $this->updateCallHistoryMessage($call, 'Voice call declined');
        }

        if ($data['signal_type'] === 'hangup') {
            $missed = $previousStatus === 'ringing' && !$call->started_at;
            $call->forceFill([
                'status' => $missed ? 'missed' : 'ended',
                'ended_at' => now(),
            ])->save();
            $call->participants()->where('user_id', $request->user()->id)->update(['left_at' => now()]);
            $this->updateCallHistoryMessage($call, $missed ? 'Missed voice call' : 'Voice call ended');
        }

        return response()->json([
            'signal' => $this->callSignalData($signal->load('user')),
            'call' => $this->callData($call->load(['conversation.users.department', 'conversation.users.position', 'participants.user.department', 'signals.user']), $request->user()),
        ]);
    }

    public function heartbeat(Request $request)
    {
        $this->touch($request);
        return response()->json(['ok' => true]);
    }

    private function availableUsers(Request $request, bool $includeCurrentUser = false)
    {
        $user = $request->user();
        $query = User::query()->where('status', 1)->with(['department','position']);

        if (!$includeCurrentUser) {
            $query->where('id', '!=', $user->id);
        }

        if (!$user->isSuperAdmin()) {
            $campusIds = $user->accessibleCampuses()->pluck('tb_school_info.id');
            $query->where(function ($query) use ($campusIds, $user) {
                $query->whereHas('campuses', fn ($campus) => $campus->whereIn('tb_school_info.id', $campusIds));
                if ($user->department_id) {
                    $query->orWhere('department_id', $user->department_id);
                }
            });
        }

        return $query->orderBy('name')->get();
    }

    private function sendChatPush(ChatConversation $conversation, ChatMessage $message): void
    {
        $message->loadMissing('user');
        $conversation->loadMissing('users');
        $recipientIds = $conversation->users
            ->where('id', '!=', $message->user_id)
            ->pluck('id');

        app(WebPushService::class)->sendToUsers($recipientIds, [
            'title' => $conversation->type === 'group' ? ($conversation->title ?: 'Group chat') : ($message->user?->name ?: 'New chat message'),
            'body' => $message->message_type === 'voice' ? 'Voice message' : Str::limit(strip_tags($message->message), 120),
            'url' => route('chat.index', ['widget' => 1, 'conversation' => $conversation->id]),
            'tag' => 'school-chat-'.$conversation->id,
        ]);
    }

    private function authorizeMember(Request $request, ChatConversation $conversation): void
    {
        abort_unless($conversation->users()->whereKey($request->user()->id)->exists(), 403);
    }

    private function authorizeGroupManager(Request $request, ChatConversation $conversation): void
    {
        abort_unless($this->isGroupManager($conversation, $request->user()), 403);
    }

    private function authorizeGroupOwner(Request $request, ChatConversation $conversation): void
    {
        abort_unless((int) $conversation->created_by === (int) $request->user()->id, 403);
    }

    private function isGroupManager(ChatConversation $conversation, User $user): bool
    {
        if ($conversation->type !== 'group') return false;
        if ((int) $conversation->created_by === (int) $user->id) return true;

        return $conversation->users()
            ->whereKey($user->id)
            ->wherePivot('role', 'admin')
            ->exists();
    }

    private function authorizeCallMember(Request $request, ChatCall $call): void
    {
        abort_unless($call->participants()->where('user_id', $request->user()->id)->exists(), 403);
    }

    private function touch(Request $request): void
    {
        $user = $request->user();
        if (!$user->last_seen_at || $user->last_seen_at->lt(now()->subMinute())) {
            $user->forceFill(['last_seen_at' => now()])->saveQuietly();
        }
    }

    private function conversationData(ChatConversation $conversation, User $user): array
    {
        $otherUsers = $conversation->users->where('id', '!=', $user->id);
        $pivot = $conversation->users->firstWhere('id', $user->id)?->pivot;
        $unread = $conversation->messages()
            ->where('user_id', '!=', $user->id)
            ->when($pivot?->last_read_at, fn ($query, $date) => $query->where('created_at', '>', $date))
            ->count();

        $latestCall = $conversation->calls()->latest()->first();

        return [
            'id' => $conversation->id,
            'type' => $conversation->type,
            'title' => $conversation->type === 'group' ? $conversation->title : ($otherUsers->first()?->name ?? 'Conversation'),
            'photo' => $conversation->type === 'group'
                ? ($conversation->photo_path ? asset('storage/'.$conversation->photo_path) : null)
                : ($otherUsers->first()?->photo_path ? asset('storage/'.$otherUsers->first()->photo_path) : null),
            'online' => $conversation->type === 'direct' ? ($otherUsers->first()?->last_seen_at?->greaterThan(now()->subMinutes(5)) ?? false) : $otherUsers->contains(fn ($member) => $member->last_seen_at?->greaterThan(now()->subMinutes(5)) ?? false),
            'last_seen_at' => $conversation->type === 'direct' ? $otherUsers->first()?->last_seen_at?->toISOString() : null,
            'position' => $conversation->type === 'direct' ? $otherUsers->first()?->position?->name : null,
            'created_by' => $conversation->created_by,
            'can_manage_group' => $this->isGroupManager($conversation, $user),
            'can_assign_group_admins' => $this->isGroupManager($conversation, $user),
            'users' => $conversation->users->map(fn ($member) => [
                'id' => $member->id,
                'name' => $member->name,
                'position' => $member->position?->name,
                'last_seen_at' => $member->last_seen_at?->toISOString(),
                'online' => $member->last_seen_at?->greaterThan(now()->subMinutes(5)) ?? false,
                'photo' => $member->photo_path ? asset('storage/'.$member->photo_path) : null,
                'role' => (int) $conversation->created_by === (int) $member->id ? 'owner' : ($member->pivot?->role ?: 'member'),
                'is_owner' => (int) $conversation->created_by === (int) $member->id,
                'is_admin' => ($member->pivot?->role ?: 'member') === 'admin',
            ]),
            'last_message' => $conversation->messages->first()?->message,
            'unread_messages' => $unread,
            'latest_call_status' => $latestCall?->status,
        ];
    }

    private function replyTarget(Request $request, ChatConversation $conversation, ?int $id): ?int
    {
        if ($id === null) return null;
        $reply = $conversation->messages()->whereKey($id)
            ->whereDoesntHave('hiddenByUsers', fn ($query) => $query->whereKey($request->user()->id))->first();
        if (!$reply) throw ValidationException::withMessages([
            'reply_to_message_id' => 'The message you are replying to is no longer available in this conversation. Choose another message or cancel the reply.',
        ]);

        return $reply->id;
    }

    private function replyData(ChatMessage $message, ?User $viewer): ?array
    {
        if (!$message->reply_to_message_id) return null;
        $message->loadMissing(['replyTo.user:id,name', 'replyTo.hiddenByUsers:users.id']);
        $reply = $message->replyTo;
        if (!$reply || (int) $reply->conversation_id !== (int) $message->conversation_id
            || ($viewer && $reply->hiddenByUsers->contains('id', $viewer->id))) {
            return ['id' => $message->reply_to_message_id, 'unavailable' => true];
        }

        return ['id' => $reply->id, 'user_name' => $reply->user?->name,
            'message' => Str::limit($reply->message ?: ($reply->media_name ?: 'Message'), 180),
            'message_type' => $reply->message_type ?? 'text', 'unavailable' => false];
    }

    private function reactionData(ChatMessage $message, ?User $viewer): array
    {
        $message->loadMissing('reactions.user:id,name');

        return $message->reactions->groupBy('emoji')->map(fn ($reactions, $emoji) => [
            'emoji' => $emoji,
            'count' => $reactions->count(),
            'reacted' => $viewer && $reactions->contains(fn ($reaction) => (int) $reaction->user_id === (int) $viewer->id),
            'users' => $reactions->map(fn ($reaction) => ['id' => $reaction->user_id, 'name' => $reaction->user?->name])->values()->all(),
        ])->values()->all();
    }

    private function messageData(ChatMessage $message, ?ChatConversation $conversation = null, ?User $viewer = null): array
    {
        $readBy = collect();
        $unreadBy = collect();
        if ($conversation && $viewer) {
            $readBy = $conversation->users
                ->filter(fn ($member) => $member->id !== $viewer->id && $member->pivot?->last_read_at && $member->pivot->last_read_at >= $message->created_at)
                ->map(function ($member) {
                    $readAt = $member->pivot?->last_read_at ? Carbon::parse($member->pivot->last_read_at) : null;

                    return [
                        'id' => $member->id,
                        'name' => $member->name,
                        'photo' => $member->photo_path ? asset('storage/'.$member->photo_path) : null,
                        'read_at' => $readAt?->format('d-m-Y H:i'),
                    ];
                })
                ->values();

            $unreadBy = $conversation->users
                ->filter(fn ($member) => $member->id !== $viewer->id && $member->id !== $message->user_id && (!$member->pivot?->last_read_at || $member->pivot->last_read_at < $message->created_at))
                ->map(fn ($member) => [
                    'id' => $member->id,
                    'name' => $member->name,
                    'photo' => $member->photo_path ? asset('storage/'.$member->photo_path) : null,
                ])
                ->values();
        }

        return [
            'id' => $message->id,
            'message' => $message->message,
            'message_type' => $message->message_type ?? 'text',
            'media_url' => $message->media_path ? asset('storage/'.$message->media_path) : null,
            'media_download_url' => $message->media_path ? route('chat.messages.download', $message) : null,
            'media_name' => $message->media_name,
            'media_mime' => $message->media_mime,
            'media_duration_seconds' => $message->media_duration_seconds,
            'created_at' => $message->created_at?->format('d-m-Y H:i'),
            'user_id' => $message->user_id,
            'user_name' => $message->user?->name,
            'user_photo' => $message->user?->photo_path ? asset('storage/'.$message->user->photo_path) : null,
            'user_online' => $message->user?->last_seen_at?->greaterThan(now()->subMinutes(5)) ?? false,
            'read_by' => $readBy,
            'unread_by' => $unreadBy,
            'reactions' => $this->reactionData($message, $viewer),
            'can_react' => (bool) $viewer,
            'can_reply' => (bool) $viewer,
            'reply_to' => $this->replyData($message, $viewer),
            'can_delete_for_me' => (bool) $viewer,
            'can_delete_for_everyone' => $viewer && $conversation && (
                $conversation->type === 'direct'
                || $message->user_id === $viewer->id
                || ($conversation->type === 'group' && $this->isGroupManager($conversation, $viewer))
            ),
            'can_delete' => (bool) $viewer,
        ];
    }

    private function ensureCallHistoryMessages(ChatConversation $conversation): void
    {
        $conversation->calls()->oldest()->get()->each(function (ChatCall $call) use ($conversation) {
            $messageId = $call->meta['message_id'] ?? null;
            if ($messageId && ChatMessage::query()->whereKey($messageId)->where('conversation_id', $conversation->id)->exists()) {
                return;
            }

            $message = new ChatMessage([
                'user_id' => $call->created_by,
                'message' => $this->callHistoryText($call),
                'message_type' => 'call',
            ]);
            $message->created_at = $call->created_at;
            $message->updated_at = $call->updated_at;
            $conversation->messages()->save($message);

            $call->forceFill(['meta' => array_merge($call->meta ?? [], ['message_id' => $message->id])])->save();
        });
    }

    private function callHistoryText(ChatCall $call): string
    {
        return match ($call->status) {
            'active' => 'Voice call connected',
            'declined' => 'Voice call declined',
            'missed' => 'Missed voice call',
            'ended' => $call->started_at ? 'Voice call ended' : 'Missed voice call',
            default => 'Voice call started',
        };
    }

    private function createCallHistoryMessage(ChatConversation $conversation, ChatCall $call, string $message): ChatMessage
    {
        return $conversation->messages()->create([
            'user_id' => $call->created_by,
            'message' => $message,
            'message_type' => 'call',
        ]);
    }

    private function updateCallHistoryMessage(ChatCall $call, string $message): void
    {
        $messageId = $call->meta['message_id'] ?? null;
        if (!$messageId) return;

        ChatMessage::query()
            ->whereKey($messageId)
            ->where('conversation_id', $call->conversation_id)
            ->update([
                'message' => $message,
                'updated_at' => now(),
            ]);

        $call->conversation?->touch();
    }

    private function callData(ChatCall $call, User $viewer): array
    {
        $participants = $call->participants->map(function ($participant) use ($viewer) {
            $member = $participant->user;

            return [
                'id' => $member?->id,
                'name' => $member?->name,
                'online' => $member?->last_seen_at?->greaterThan(now()->subMinutes(5)) ?? false,
                'role' => $participant->role,
                'joined_at' => $participant->joined_at?->format('d-m-Y H:i'),
                'is_self' => $member?->id === $viewer->id,
            ];
        })->values();

        return [
            'id' => $call->id,
            'conversation_id' => $call->conversation_id,
            'title' => $call->conversation?->type === 'group'
                ? ($call->conversation?->title ?? 'Voice Call')
                : ($call->conversation?->users->firstWhere('id', '!=', $viewer->id)?->name ?? 'Voice Call'),
            'status' => $call->status,
            'call_type' => $call->call_type,
            'created_by' => $call->created_by,
            'started_at' => $call->started_at?->format('d-m-Y H:i'),
            'ended_at' => $call->ended_at?->format('d-m-Y H:i'),
            'participants' => $participants,
            'signals' => $call->signals->map(fn ($signal) => $this->callSignalData($signal))->values(),
            'is_caller' => $call->created_by === $viewer->id,
        ];
    }

    private function callSignalData(ChatCallSignal $signal): array
    {
        return [
            'id' => $signal->id,
            'user_id' => $signal->user_id,
            'signal_type' => $signal->signal_type,
            'payload' => $signal->payload,
            'created_at' => $signal->created_at?->format('d-m-Y H:i:s'),
        ];
    }
}
