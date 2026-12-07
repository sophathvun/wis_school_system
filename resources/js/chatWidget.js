import {startBackgroundPolling} from './helpers/backgroundPolling.js';
import {chatPresenceLabel} from './helpers/chatPresence.js';
import { renderMessageReactions, createMessageReactionController } from './helpers/chatReactions.js';
import { bindChatFullscreen } from './helpers/chatFullscreen.js';
import { renderReplyQuote, createMessageReplyController } from './helpers/chatReplies.js';
import { bindChatComposerKeyboard } from './helpers/chatComposerKeyboard.js';
import { bindChatScrollToLatest } from './helpers/chatScrollToLatest.js';
import { bindChatComposerResize } from './helpers/chatComposerResize.js';
import { renderGroupActions, showGroupMembers } from './helpers/chatGroupMembers.js';
import { bindChatAttachmentPaste, prepareChatAttachment } from './helpers/chatAttachmentPaste.js';
import { bindChatImageEditor } from './helpers/chatImageEditor.js';

            document.addEventListener('DOMContentLoaded', () => {
                const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
                const widget = document.getElementById('school-chat-widget');
                if (!widget) return;

                const routes = {
                    users: widget.dataset.usersUrl || '',
                    conversations: widget.dataset.conversationsUrl || '',
                    unread: widget.dataset.unreadUrl || '',
                    create: widget.dataset.createUrl || '',
                    heartbeat: widget.dataset.heartbeatUrl || '',
                    chatBase: widget.dataset.chatBaseUrl || widget.dataset.messagesBase || '',
                    messagesBase: widget.dataset.messagesBase || '',
                    callsPending: widget.dataset.callsPendingUrl || '',
                    callsBase: widget.dataset.callsBase || '',
                };

                const launcher = document.getElementById('school-chat-launcher');
                const drawer = document.getElementById('school-chat-drawer');
                bindChatFullscreen(drawer,{buttons:widget.querySelectorAll('[data-chat-fullscreen]'),bodyClass:'school-chat-fullscreen-open',resetOnHide:true});
                const minimize = document.getElementById('school-chat-minimize');
                const unreadBadge = document.getElementById('school-chat-unread-badge');
                const search = document.getElementById('school-chat-search');
                const newGroupButton = document.getElementById('school-chat-new-group');
                const conversationsPane = document.getElementById('school-chat-conversations-pane');
                const peoplePane = document.getElementById('school-chat-people-pane');
                const conversationPane = document.getElementById('school-chat-conversation-pane');
                const backButton = document.getElementById('school-chat-back');
                const conversationTitle = document.getElementById('school-chat-conversation-title');
                const conversationPhoto = document.getElementById('school-chat-conversation-photo');
                const conversationMinimize = document.getElementById('school-chat-conversation-minimize');
                const conversationMembers = document.getElementById('school-chat-conversation-members');
                const groupControls = document.getElementById('school-chat-group-controls');
                const groupMenuButton = document.getElementById('school-chat-group-menu');
                const renameGroupButton = document.getElementById('school-chat-rename-group');
                const addGroupMembersButton = document.getElementById('school-chat-add-group-members');
                const groupPhotoButton = document.getElementById('school-chat-group-photo');
                const groupAdminsButton = document.getElementById('school-chat-group-admins');
                const groupPhotoFile = document.getElementById('school-chat-group-photo-file');
                const messagesBox = document.getElementById('school-chat-messages');
                const form = document.getElementById('school-chat-form');
                const input = document.getElementById('school-chat-input');
                const callStartButton = document.getElementById('school-chat-call-start');
                const recordVoiceButton = document.getElementById('school-chat-record-voice');
                const attachButton = document.getElementById('school-chat-attach');
                const moreActionsButton = document.getElementById('school-chat-more-actions');
                const actionsMenu = document.getElementById('school-chat-actions-menu');
                const fileInput = document.getElementById('school-chat-file');
                const attachmentPreview = document.getElementById('school-chat-attachment-preview');
                const emojiButton = document.getElementById('school-chat-emoji');
                const emojiPicker = document.getElementById('school-chat-emoji-picker');
                const emojiGrid = document.getElementById('school-chat-emoji-grid');
                const callPanel = document.getElementById('school-chat-call-panel');
                const callTitle = document.getElementById('school-chat-call-title');
                const callStatus = document.getElementById('school-chat-call-status');
                const callAcceptButton = document.getElementById('school-chat-call-accept');
                const callMuteButton = document.getElementById('school-chat-call-mute');
                const callEndButton = document.getElementById('school-chat-call-end');
                const remoteAudio = document.getElementById('school-chat-remote-audio');
                const tabButtons = widget.querySelectorAll('[data-school-chat-tab]');
                const currentUserId = Number(widget.dataset.currentUserId || 0);
                const currentUserName = (widget.dataset.currentUserName || '').trim().toLowerCase();
                const currentUserPhoto = widget.dataset.currentUserPhoto || null;
                const esc = value => String(value ?? '').replace(/[&<>"']/g, ch => ({
                    '&': '&amp;',
                    '<': '&lt;',
                    '>': '&gt;',
                    '"': '&quot;',
                    "'": '&#039;'
                } [ch]));
                let conversations = [];
                let users = [];
                let activeConversationId = null;
                let activeTab = 'conversations';
                let activeConversation = null;
                let autoVoicePlayback = false;
                let groupMode = false;
                let groupAddMode = false;
                let groupAdminMode = false;
                let groupAddConversationId = null;
                let groupSelectedUserIds = new Set();
                let groupDraftTitle = '';
                let loadingConversation = false;
                let mediaRecorder = null;
                let voiceChunks = [];
                let voiceStartedAt = null;
                let voiceTimer = null;
                let localStream = null;
                let peerConnection = null;
                let activeCall = null;
                let processedSignalIds = new Set();
                let queuedIceCandidates = [];
                let callMuted = false;
                let callAcceptedBySelf = false;
                let callResetting = false;
                let launcherDrag = null;
                let suppressLauncherClick = false;
                let selectedAttachment = null;
                let attachmentPreviewUrl = null;
                let voiceMimeType = 'audio/webm';

                const unavailableVoiceTitle = window.isSecureContext
                    ? 'Voice is unavailable in this browser.'
                    : 'Voice and call need HTTPS, localhost, or a trusted secure address.';
                const supportsVoiceRecording = () => Boolean(window.isSecureContext && navigator.mediaDevices?.getUserMedia && window.MediaRecorder);
                const supportsLiveCall = () => Boolean(window.isSecureContext && navigator.mediaDevices?.getUserMedia && window.RTCPeerConnection);

                const markVoiceRecordingUnavailable = () => {
                    if (!recordVoiceButton) return;
                    recordVoiceButton.disabled = true;
                    recordVoiceButton.classList.add('school-chat-voice-unavailable');
                    recordVoiceButton.title = unavailableVoiceTitle;
                    recordVoiceButton.setAttribute('aria-disabled', 'true');
                };

                const markLiveCallUnavailable = () => {
                    if (!callStartButton) return;
                    callStartButton.disabled = true;
                    callStartButton.classList.add('school-chat-voice-unavailable');
                    callStartButton.title = unavailableVoiceTitle;
                    callStartButton.setAttribute('aria-disabled', 'true');
                };

                if (!supportsVoiceRecording()) {
                    markVoiceRecordingUnavailable();
                }
                if (!supportsLiveCall()) {
                    markLiveCallUnavailable();
                }

                const preferredVoiceType = () => {
                    const types = ['audio/webm;codecs=opus', 'audio/webm', 'audio/ogg;codecs=opus', 'audio/ogg',
                        'audio/mp4'
                    ];
                    return types.find((type) => MediaRecorder.isTypeSupported?.(type)) || '';
                };

                const voiceExtension = (mimeType) => {
                    if (mimeType.includes('ogg')) return 'ogg';
                    if (mimeType.includes('mp4')) return 'm4a';
                    return 'webm';
                };

                const setVoiceButtonIdle = () => {
                    window.clearInterval(voiceTimer);
                    voiceTimer = null;
                    recordVoiceButton.classList.remove('school-chat-recording', 'school-chat-sending-voice');
                    recordVoiceButton.innerHTML = '<i class="ti ti-microphone"></i>';
                    recordVoiceButton.title = 'Record voice message';
                };

                const setVoiceButtonRecording = () => {
                    recordVoiceButton.classList.add('school-chat-recording');
                    recordVoiceButton.title = 'Stop and send voice message';
                    const render = () => {
                        const seconds = Math.max(0, Math.floor((Date.now() - voiceStartedAt) / 1000));
                        recordVoiceButton.innerHTML =
                            `<i class="ti ti-player-stop"></i><span class="ms-1">${seconds}s</span>`;
                    };
                    render();
                    voiceTimer = window.setInterval(render, 1000);
                };

                const setVoiceButtonSending = () => {
                    window.clearInterval(voiceTimer);
                    voiceTimer = null;
                    recordVoiceButton.classList.remove('school-chat-recording');
                    recordVoiceButton.classList.add('school-chat-sending-voice');
                    recordVoiceButton.innerHTML = '<span class="spinner-border spinner-border-sm"></span>';
                    recordVoiceButton.title = 'Sending voice message';
                };

                const clamp = (value, min, max) => Math.min(Math.max(value, min), max);

                const dockLauncher = () => {
                    if (launcher.parentElement !== document.body) {
                        document.body.appendChild(launcher);
                    }

                    launcher.style.setProperty('position', 'fixed', 'important');
                    launcher.style.setProperty('right', '1.25rem', 'important');
                    launcher.style.setProperty('bottom', '1.75rem', 'important');
                    launcher.style.setProperty('left', 'auto', 'important');
                    launcher.style.setProperty('top', 'auto', 'important');
                    launcher.style.setProperty('z-index', '2147483646', 'important');
                    launcher.style.setProperty('transform', 'none', 'important');
                };

                dockLauncher();

                const api = async (url, options = {}) => {
                    const response = await fetch(url, {
                        headers: {
                            'X-CSRF-TOKEN': csrf,
                            'Accept': 'application/json',
                            'Content-Type': 'application/json',
                            ...(options.headers || {}),
                        },
                        credentials: 'same-origin',
                        ...options,
                    });

                    const data = await response.json().catch(() => ({}));
                    if (!response.ok) {
                        throw new Error(data.message || 'Unable to complete the request.');
                    }

                    return data;
                };

                const postForm = async (url, formData) => {
                    const response = await fetch(url, {
                        method: 'POST',
                        headers: {
                            'X-CSRF-TOKEN': csrf,
                            'Accept': 'application/json',
                        },
                        credentials: 'same-origin',
                        body: formData,
                    });

                    const data = await response.json().catch(() => ({}));
                    if (!response.ok) {
                        throw new Error(data.message || 'Unable to upload the audio.');
                    }

                    return data;
                };

                const showChatAlert = async (title, message = '', icon = 'info') => {
                    if (window.Swal) {
                        await window.Swal.fire({
                            icon,
                            title,
                            text: message,
                            confirmButtonText: 'OK',
                            confirmButtonColor: icon === 'error' ? '#d63939' : '#206bc4',
                        });
                        return;
                    }
                    alert(message || title);
                };

                const showChatSuccess = async (title, message = '') => {
                    if (window.Swal) {
                        await window.Swal.fire({
                            icon: 'success',
                            title,
                            text: message,
                            timer: 1600,
                            showConfirmButton: false,
                        });
                        return;
                    }
                    alert(message || title);
                };

                const setTab = (tab) => {
                    activeTab = tab;
                    drawer.classList.toggle('conversation-open', Boolean(activeConversationId) && !groupMode && !groupAddMode && !groupAdminMode);
                    tabButtons.forEach((button) => button.classList.toggle('active', button.dataset
                        .schoolChatTab === tab));
                    conversationsPane.classList.toggle('d-none', tab !== 'conversations' || !!activeConversationId);
                    peoplePane.classList.toggle('d-none', tab !== 'people' || !!activeConversationId);
                };

                const renderLauncherBadge = (count) => {
                    const unread = Number(count || 0);
                    unreadBadge.textContent = unread > 99 ? '99+' : unread;
                    unreadBadge.classList.toggle('d-none', unread === 0);
                };

                const renderConversations = () => {
                    const term = search.value.trim().toLowerCase();
                    const listPhoto = (conversation) => {
                        const content = conversation.photo ?
                            `<img src="${esc(conversation.photo)}" alt="${esc(conversation.title || 'Staff')}" class="chat-mini-photo">` :
                            `<i class="ti ti-${conversation.type === 'group' ? 'users' : 'user'}"></i>`;
                        const statusDot = conversation.type === 'direct' ?
                            `<span class="chat-mini-presence-dot ${conversation.online ? 'online' : ''}" title="${conversation.online ? 'Online' : 'Offline'}"></span>` :
                            '';

                        return `<span class="chat-mini-photo-wrap w-100 h-100">${content}${statusDot}</span>`;
                    };
                    const html = conversations
                        .filter((conversation) => {
                            const text = `${conversation.title} ${conversation.last_message || ''}`
                            .toLowerCase();
                            return text.includes(term);
                        })
                        .map((conversation) => `
                <div class="chat-mini-item px-3 py-3 border-bottom ${conversation.id === activeConversationId ? 'active' : ''}" data-conversation-id="${conversation.id}">
                    <div class="d-flex align-items-center gap-3">
                        <div class="avatar avatar-sm chat-mini-avatar ${conversation.type === 'group' ? 'bg-primary-lt text-primary' : 'bg-secondary-lt text-secondary'}">
                            ${listPhoto(conversation)}
                        </div>
                        <div class="flex-fill min-w-0">
                            <div class="fw-semibold text-truncate">${esc(conversation.title)}</div>
                            ${conversation.type==='direct'?`<div class="small text-secondary text-truncate">${esc(conversation.position||'Staff')}</div>`:''}
                            <div class="small text-secondary text-truncate">${conversation.type === 'direct' ? esc(chatPresenceLabel(conversation)) + ' &bull; ' : ''}${esc(conversation.last_message || 'No messages yet')}</div>
                        </div>
                        ${conversation.unread_messages ? `<span class="badge bg-red text-white">${conversation.unread_messages}</span>` : ''}
                    </div>
                </div>
            `).join('');

                    conversationsPane.innerHTML = html ||
                        '<div class="chat-mini-empty"><div><i class="ti ti-messages fs-1"></i><div class="mt-2">No conversations yet.</div></div></div>';
                    conversationsPane.querySelectorAll('[data-conversation-id]').forEach((item) => {
                        item.addEventListener('click', () => openConversation(Number(item.dataset
                            .conversationId)));
                    });
                };

                const renderPeople = () => {
                    const term = search.value.trim().toLowerCase();
                    const isSelf = (user) => Boolean(user.is_current_user) || Number(user.id) === currentUserId || (currentUserName && String(user.name || '').trim().toLowerCase() === currentUserName);
                    const activeMemberIds = new Set((activeConversation?.users || []).map((user) => Number(user.id)));
                    const visibleUsers = users
                        .filter((user) => `${user.name} ${user.position || ''} ${user.department || ''}`.toLowerCase().includes(term))
                        .filter((user) => !groupAdminMode || activeMemberIds.has(Number(user.id)))
                        .sort((a, b) => Number(isSelf(b)) - Number(isSelf(a)));
                    const composer = groupMode ? `
                <div class="chat-mini-group-composer border-bottom p-3">
                    <div class="d-flex align-items-center justify-content-between gap-2 mb-2">
                        <div class="fw-semibold"><i class="ti ti-users-plus me-1"></i>New Group Chat</div>
                        <button type="button" class="btn btn-sm btn-outline-secondary" data-group-cancel>Cancel</button>
                    </div>
                    <input type="text" class="form-control form-control-sm mb-2" data-group-title placeholder="Group name (optional)" value="${esc(groupDraftTitle)}">
                    <div class="small text-secondary mb-2">Select at least 2 staff members.</div>
                    <button type="button" class="btn btn-primary btn-sm w-100" data-group-create ${groupSelectedUserIds.size < 2 ? 'disabled' : ''}>
                        Create Group (${groupSelectedUserIds.size})
                    </button>
                </div>
            ` : (groupAddMode ? `
                <div class="chat-mini-group-composer border-bottom p-3">
                    <div class="d-flex align-items-center justify-content-between gap-2 mb-2">
                        <div class="fw-semibold"><i class="ti ti-user-plus me-1"></i>Add Group Members</div>
                        <button type="button" class="btn btn-sm btn-outline-secondary" data-group-cancel>Cancel</button>
                    </div>
                    <div class="small text-secondary mb-2">Select staff members to add to ${esc(activeConversation?.title || 'this group')}.</div>
                    <button type="button" class="btn btn-primary btn-sm w-100" data-group-add ${groupSelectedUserIds.size < 1 ? 'disabled' : ''}>
                        Add Members (${groupSelectedUserIds.size})
                    </button>
                </div>
            ` : (groupAdminMode ? `
                <div class="chat-mini-group-composer border-bottom p-3">
                    <div class="d-flex align-items-center justify-content-between gap-2 mb-2">
                        <div class="fw-semibold"><i class="ti ti-shield-star me-1"></i>Group Admins</div>
                        <button type="button" class="btn btn-sm btn-outline-secondary" data-group-cancel>Cancel</button>
                    </div>
                    <div class="small text-secondary mb-2">Select members who can help manage this group.</div>
                    <button type="button" class="btn btn-primary btn-sm w-100" data-group-admin-save>
                        Save Admins (${groupSelectedUserIds.size})
                    </button>
                </div>
            ` : ''));
                    const html = visibleUsers.map((user) => {
                            const isCurrentUser = isSelf(user);
                            const isOnline = isCurrentUser || Boolean(user.online);
                            const isExistingMember = activeMemberIds.has(Number(user.id));
                            const memberInfo = (activeConversation?.users || []).find((member) => Number(member.id) === Number(user.id));
                            const isOwner = Boolean(memberInfo?.is_owner);
                            const selected = groupSelectedUserIds.has(Number(user.id));
                            let action = '';
                            if (groupMode || groupAddMode || groupAdminMode) {
                                if (isCurrentUser) action = '<span class="badge bg-primary-lt text-primary rounded-pill">You</span>';
                                else if (groupAdminMode && !isExistingMember) action = '<span class="badge bg-secondary-lt text-secondary rounded-pill">Not member</span>';
                                else if (groupAdminMode && isOwner) action = '<span class="badge bg-primary-lt text-primary rounded-pill">Owner</span>';
                                else if (groupAddMode && isExistingMember) action = '<span class="badge bg-secondary-lt text-secondary rounded-pill">Member</span>';
                                else action = `<label class="form-check m-0"><input class="form-check-input" type="checkbox" data-group-user="${user.id}" ${selected ? 'checked' : ''}></label>`;
                            } else {
                                action = isCurrentUser
                                    ? '<span class="badge bg-primary-lt text-primary rounded-pill">You</span>'
                                    : `<button type="button" class="btn btn-outline-primary btn-sm" data-user-chat="${user.id}">Chat</button>`;
                            }
                            return `
                <div class="chat-mini-item px-3 py-3 border-bottom ${isCurrentUser ? 'chat-mini-item-current' : ''} ${selected ? 'active' : ''}" data-user-id="${user.id}" data-current-user="${isCurrentUser ? 'true' : 'false'}">
                    <div class="d-flex align-items-center gap-3">
                        <div class="avatar avatar-sm chat-mini-avatar ${user.photo ? '' : 'bg-primary-lt text-primary'}">
                            ${user.photo ? `<img src="${esc(user.photo)}" alt="${esc(user.name)}" class="chat-mini-photo">` : '<i class="ti ti-user"></i>'}
                        </div>
                        <div class="flex-fill min-w-0">
                            <div class="d-flex align-items-center gap-2">
                                <div class="fw-semibold text-truncate">${esc(user.name)}</div>
                                <span class="chat-mini-status ${isOnline ? 'online' : ''}" title="${isOnline ? 'Online' : 'Offline'}"></span>
                            </div>
                            <div class="small text-secondary text-truncate" title="${esc(user.position || 'Staff')}">${esc(user.position || 'Staff')}</div>
                            <div class="small text-secondary">${esc(chatPresenceLabel({...user,online:isOnline}))}</div>
                        </div>
                        ${!isCurrentUser && !groupMode && user.unread_messages ? `<span class="badge bg-red text-white rounded-pill">${user.unread_messages > 99 ? '99+' : user.unread_messages}</span>` : ''}
                        ${action}
                    </div>
                </div>
            `;
                        }).join('');

                    peoplePane.innerHTML = composer + (html || '<div class="chat-mini-empty"><div><i class="ti ti-user-search fs-1"></i><div class="mt-2">No staff found.</div></div></div>');
                    peoplePane.querySelector('[data-group-cancel]')?.addEventListener('click', () => {
                        groupMode = false;
                        groupAddMode = false;
                        groupAdminMode = false;
                        groupAddConversationId = null;
                        groupSelectedUserIds = new Set();
                        if (activeConversationId) {
                            setTab('conversations');
                            conversationPane.classList.remove('d-none');
                            conversationPane.classList.add('d-flex');
                            peoplePane.classList.add('d-none');
                        }
                        renderPeople();
                    });
                    peoplePane.querySelector('[data-group-title]')?.addEventListener('input', (event) => {
                        groupDraftTitle = event.target.value;
                    });
                    peoplePane.querySelector('[data-group-create]')?.addEventListener('click', () => {
                        const title = peoplePane.querySelector('[data-group-title]')?.value || groupDraftTitle;
                        startGroupChat(Array.from(groupSelectedUserIds), title).catch((error) => showChatAlert('Unable to create group chat', error.message || 'Please try again.', 'error'));
                    });
                    peoplePane.querySelector('[data-group-add]')?.addEventListener('click', () => {
                        addMembersToActiveGroup(Array.from(groupSelectedUserIds)).catch((error) => showChatAlert('Unable to add members', error.message || 'Please try again.', 'error'));
                    });
                    peoplePane.querySelector('[data-group-admin-save]')?.addEventListener('click', () => {
                        saveGroupAdmins(Array.from(groupSelectedUserIds)).catch((error) => showChatAlert('Unable to save group admins', error.message || 'Please try again.', 'error'));
                    });
                    peoplePane.querySelectorAll('[data-group-user]').forEach((checkbox) => {
                        checkbox.addEventListener('change', (event) => {
                            const id = Number(checkbox.dataset.groupUser);
                            if (event.target.checked) groupSelectedUserIds.add(id);
                            else groupSelectedUserIds.delete(id);
                            renderPeople();
                        });
                    });
                    peoplePane.querySelectorAll('[data-user-id]').forEach((item) => {
                        item.addEventListener('click', (event) => {
                            if (item.dataset.currentUser === 'true' || event.target.closest('button[data-user-chat], input, label, button')) return;
                            if (groupMode || groupAddMode || groupAdminMode) {
                                const id = Number(item.dataset.userId);
                                if (groupAddMode && activeMemberIds.has(id)) return;
                                if (groupAdminMode && (!activeMemberIds.has(id) || (activeConversation?.users || []).find((member) => Number(member.id) === id)?.is_owner)) return;
                                if (groupSelectedUserIds.has(id)) groupSelectedUserIds.delete(id);
                                else groupSelectedUserIds.add(id);
                                renderPeople();
                                return;
                            }
                            startDirectChat(Number(item.dataset.userId)).catch((error) => alert(
                                error.message || 'Unable to start chat.'));
                        });
                    });
                    peoplePane.querySelectorAll('[data-user-chat]').forEach((button) => {
                        button.addEventListener('click', (event) => {
                            event.preventDefault();
                            event.stopPropagation();
                            startDirectChat(Number(button.dataset.userChat)).catch((error) => alert(
                                error.message || 'Unable to start chat.'));
                        });
                    });
                };
                const isAudioPlaybackActive = () => Array.from(messagesBox.querySelectorAll('audio')).some((audio) => !audio.paused && !audio.ended);

                const refreshMessagesForVoicePlayback = async () => {
                    if (!activeConversationId) return;
                    const data = await api(`${routes.messagesBase}/${activeConversationId}/messages`);
                    activeConversation = data.conversation;
                    activeConversation.messages = data.messages || [];
                    renderConversationView({ scrollToLatest: true });
                };

                const nextVoiceMessageAfter = (messageId) => {
                    const messages = activeConversation?.messages || [];
                    const currentIndex = messages.findIndex((message) => Number(message.id) === Number(messageId));
                    if (currentIndex < 0) return null;
                    return messages.slice(currentIndex + 1).find((message) => message.message_type === 'voice' && message.media_url) || null;
                };

                const playNextVoiceMessage = async (messageId) => {
                    if (!autoVoicePlayback) return;
                    let next = nextVoiceMessageAfter(messageId);
                    if (!next) {
                        await refreshMessagesForVoicePlayback().catch(() => {});
                        next = nextVoiceMessageAfter(messageId);
                    }
                    if (!next) {
                        autoVoicePlayback = false;
                        return;
                    }
                    let nextAudio = messagesBox.querySelector(`audio[data-voice-message-id="${next.id}"]`);
                    if (!nextAudio) {
                        await refreshMessagesForVoicePlayback().catch(() => {});
                        nextAudio = messagesBox.querySelector(`audio[data-voice-message-id="${next.id}"]`);
                    }
                    if (nextAudio) {
                        nextAudio.play().catch(() => {
                            autoVoicePlayback = false;
                        });
                    } else {
                        autoVoicePlayback = false;
                    }
                };

                const attachVoicePlaybackHandlers = () => {
                    messagesBox.querySelectorAll('audio[data-voice-message-id]').forEach((audio) => {
                        audio.addEventListener('play', () => {
                            autoVoicePlayback = true;
                            messagesBox.querySelectorAll('audio[data-voice-message-id]').forEach((other) => {
                                if (other !== audio && !other.paused) other.pause();
                            });
                        });
                        audio.addEventListener('pause', () => {
                            if (!audio.ended) autoVoicePlayback = false;
                        });
                        audio.addEventListener('ended', () => {
                            playNextVoiceMessage(Number(audio.dataset.voiceMessageId)).catch(() => {
                                autoVoicePlayback = false;
                            });
                        });
                    });
                };

                const scrollMessagesToLatest = () => {
                    const scroll = () => {
                        messagesBox.scrollTop = messagesBox.scrollHeight;
                        latestScroll.refresh();
                    };
                    scroll();
                    requestAnimationFrame(scroll);
                    setTimeout(scroll, 80);
                };

                const isMessagesNearBottom = () => messagesBox.scrollHeight - messagesBox.scrollTop - messagesBox.clientHeight < 80;
                const latestScroll = bindChatScrollToLatest(messagesBox, document.getElementById('school-chat-scroll-latest'), scrollMessagesToLatest);
                const composerResize = bindChatComposerResize(input, form, messagesBox);

                const renderConversationView = (options = {}) => {
                    const shouldScrollToLatest = options.scrollToLatest ?? isMessagesNearBottom();
                    const previousScrollTop = messagesBox.scrollTop;
                    const previousScrollHeight = messagesBox.scrollHeight;
                    if (!activeConversation) return;
                    conversationTitle.textContent = activeConversation.title || 'Conversation';
                    conversationPhoto.innerHTML = `<span class="chat-mini-photo-wrap w-100 h-100">${activeConversation.photo ? `<img src="${esc(activeConversation.photo)}" alt="${esc(activeConversation.title || 'Conversation')}" class="chat-mini-photo">` : `<i class="ti ti-${activeConversation.type === 'group' ? 'users' : 'user'}"></i>`}${activeConversation.type === 'direct' ? `<span class="chat-mini-presence-dot ${activeConversation.online ? 'online' : ''}" title="${activeConversation.online ? 'Online' : 'Offline'}"></span>` : ''}</span>`;
                    conversationMembers.classList.toggle('d-none', activeConversation.type === 'group');
                    conversationMembers.textContent = activeConversation.type === 'group' ? '' : (activeConversation.users || [])
                        .filter((user) => user.id !== currentUserId)
                        .map((user) => `${user.position || 'Staff'} · ${chatPresenceLabel(user)}`)
                        .join(', ');
                    callStartButton.classList.toggle('d-none', activeConversation.type !== 'direct');
                    groupControls?.classList.add('d-none');
                    groupMenuButton?.classList.toggle('d-none', activeConversation.type !== 'group');
                    groupAdminsButton?.classList.toggle('d-none', !activeConversation.can_assign_group_admins);
                    const avatar = (user, className = 'chat-mini-message-avatar') => {
                        const statusDot = user?.online !== undefined ?
                            `<span class="chat-mini-presence-dot ${user.online ? 'online' : ''}" title="${user.online ? 'Online' : 'Offline'}"></span>` :
                            '';
                        if (user?.photo) {
                            return `<span class="${className}" title="${esc(user.name || '')}"><img src="${esc(user.photo)}" alt="${esc(user.name || 'Staff')}" class="chat-mini-photo">${statusDot}</span>`;
                        }

                        return `<span class="${className}" title="${esc(user?.name || '')}"><i class="ti ti-user"></i>${statusDot}</span>`;
                    };
                    const messageContent = (message) => {
                        if (message.message_type === 'voice' && message.media_url) {
                            return `<div class="fw-semibold mb-1"><i class="ti ti-wave-sine me-1"></i>Voice message</div><audio controls src="${esc(message.media_url)}" data-voice-message-id="${message.id}"></audio>`;
                        }
                        if (message.message_type === 'call') {
                            const icon = /missed|declined/i.test(message.message || '') ? 'ti-phone-off' : 'ti-phone-call';
                            return `<div class="chat-mini-call-card"><i class="ti ${icon}"></i><span>${esc(message.message || 'Voice call')}</span></div>`;
                        }

                        const text = message.message && !(message.message_type !== 'text' && message.message ===
                                message.media_name) ?
                            `<div class="chat-mini-message-text">${esc(message.message)}</div>` : '';
                        const downloadUrl = message.media_download_url || message.media_url;
                        if (message.message_type === 'image' && message.media_url) {
                            return `<a href="${esc(message.media_url)}" data-chat-image data-image-name="${esc(message.media_name || 'image')}" target="_blank" rel="noopener"><img src="${esc(message.media_url)}" alt="${esc(message.media_name || 'Attached image')}" class="chat-mini-message-image"></a><div class="chat-mini-attachment-actions"><a href="${esc(message.media_url)}" data-chat-image data-image-name="${esc(message.media_name || 'image')}" target="_blank" rel="noopener"><i class="ti ti-eye"></i> View</a><a href="${esc(downloadUrl)}" rel="noopener"><i class="ti ti-download"></i> Download</a></div>${text}`;
                        }
                        if (message.message_type === 'file' && message.media_url) {
                            return `<div class="chat-mini-file-card"><i class="ti ti-file-description fs-3"></i><a href="${esc(message.media_url)}" target="_blank" rel="noopener"><span class="file-name">${esc(message.media_name || 'Attached file')}</span><small>Open attachment</small></a><a class="chat-mini-file-download" href="${esc(downloadUrl)}" rel="noopener" title="Download attachment"><i class="ti ti-download"></i></a></div>${text}`;
                        }

                        return text;
                    };
                    const messageStatus = (message) => {
                        const isMine = message.user_id === currentUserId;
                        if (isMine) {
                            const isRead = (message.read_by || []).length > 0;
                            return `<div class="chat-mini-message-meta chat-mini-message-status ${isRead ? 'read' : 'unread'}"><i class="ti ti-${isRead ? 'checks' : 'check'}"></i>${isRead ? 'Read' : 'Unread'}</div>`;
                        }

                        return '<div class="chat-mini-message-meta"><i class="ti ti-check"></i> Read</div>';
                    };
                    const receiptContent = (message) => {
                        if (message.user_id !== currentUserId) return '';
                        const readBy = message.read_by || [];
                        if (readBy.length) {
                            return `<div class="chat-mini-read-receipts">${readBy.slice(0, 5).map((user) => avatar(user, 'chat-mini-read-avatar')).join('')}</div>`;
                        }

                        return '<div class="chat-mini-read-receipts"><span class="chat-mini-delivered"><i class="ti ti-checks"></i> Sent</span></div>';
                    };
                    const detailRows = (users, emptyText, icon) => {
                        if (!users.length) {
                            return `<div class="chat-mini-message-detail-row text-secondary"><i class="ti ${icon}"></i><span>${emptyText}</span></div>`;
                        }

                        return users.map((user) => `
                <div class="chat-mini-message-detail-row">
                    ${avatar(user, 'chat-mini-read-avatar')}
                    <span class="flex-fill">${esc(user.name)}</span>
                    ${user.read_at ? `<span class="text-secondary">${esc(user.read_at)}</span>` : ''}
                </div>
            `).join('');
                    };
                    const messageDetail = (message) => {
                        const readBy = message.read_by || [];
                        const unreadBy = message.unread_by || [];
                        const isMine = message.user_id === currentUserId;
                        const readTitle = isMine ? 'Read by' : 'Message info';
                        return `
                <div class="chat-mini-message-detail ${isMine ? 'mine' : ''}" data-message-detail="${message.id}">
                    <div class="chat-mini-message-detail-title">${readTitle}</div>
                    ${isMine ? detailRows(readBy, 'Not read yet', 'ti-eye-off') : `<div class="chat-mini-message-detail-row text-secondary"><i class="ti ti-eye"></i><span>You have read this message.</span></div>`}
                    ${isMine ? `<div class="chat-mini-message-detail-title">Unread</div>${detailRows(unreadBy, 'Everyone has read this message', 'ti-checks')}` : ''}
                </div>
            `;
                    };

                    messagesBox.innerHTML = (activeConversation.messages || []).map((message) => `
            <div class="chat-mini-row ${message.user_id === currentUserId ? 'mine' : ''}">
                ${message.user_id === currentUserId ? '' : avatar({ name: message.user_name, photo: message.user_photo, online: message.user_online })}
                <div class="chat-mini-message ${message.user_id === currentUserId ? 'mine' : ''}" data-message-id="${message.id}">
                    <div class="small opacity-75 mb-1">${esc(message.user_name)} &middot; ${esc(message.created_at)}</div>
                    ${renderReplyQuote(message)}
                    ${messageContent(message)}
                    <div class="chat-reaction-slot">${renderMessageReactions(message)}</div>
                    ${messageStatus(message)}
                </div>
                ${message.user_id === currentUserId ? avatar({ name: 'You', photo: currentUserPhoto, online: true }) : ''}
            </div>
            ${messageDetail(message)}
            ${receiptContent(message)}
        `).join('') || '<div class="chat-mini-empty"><div><i class="ti ti-message-dots fs-1"></i><div class="mt-2">No messages yet. Start the conversation.</div></div></div>';
                    messagesBox.querySelectorAll('[data-message-id]').forEach((bubble) => {
                        bubble.addEventListener('click', (event) => {
                            if (event.target.closest('audio, button')) return;
                            const detail = messagesBox.querySelector(
                                `[data-message-detail="${bubble.dataset.messageId}"]`);
                            const wasOpen = detail?.classList.contains('show');
                            messagesBox.querySelectorAll('.chat-mini-message-detail.show').forEach((
                                item) => item.classList.remove('show'));
                            if (detail && !wasOpen) detail.classList.add('show');
                        });
                    });
                    reactionController.refresh();
                    replyController.refresh();
                    attachVoicePlaybackHandlers();
                    messagesBox.querySelectorAll('img').forEach((image) => {
                        if (!image.complete && shouldScrollToLatest) image.addEventListener('load', scrollMessagesToLatest, { once: true });
                    });
                    if (shouldScrollToLatest) {
                        scrollMessagesToLatest();
                    } else {
                        messagesBox.scrollTop = previousScrollTop + (messagesBox.scrollHeight - previousScrollHeight);
                    }
                    latestScroll.refresh();
                    composerResize.refresh();
                };

                const reactionController = createMessageReactionController(messagesBox, {
                    api,
                    baseUrl: routes.messagesBase,
                    getMessage: (id) => activeConversation?.messages?.find((message) => Number(message.id) === id),
                    onError: (text) => showChatAlert('Unable to react', text, 'error'),
                });

                const replyController = createMessageReplyController(messagesBox, {
                    form,
                    input,
                    getConversationId: () => activeConversationId,
                    getMessage: (id) => activeConversation?.messages?.find((message) => Number(message.id) === id),
                    onMissing: (text) => showChatAlert('Reply', text),
                    onReact: (id, emoji) => reactionController.react(id, emoji),
                    onDelete: (id, everyone) => chooseDeleteScope(id, everyone).catch((error) => showDeleteError(error.message || 'Unable to delete message.')),
                });

                const openConversation = async (id, options = {}) => {
                    if (loadingConversation) return;
                    loadingConversation = true;
                    try {
                        if (activeConversationId !== id) { replyController.clear(); clearAttachment(); }
                        activeConversationId = id;
                        const data = await api(`${routes.messagesBase}/${id}/messages`);
                        const nextMessages = data.messages || [];
                        const previousCount = activeConversation?.messages?.length || 0;
                        const latestChanged = (activeConversation?.messages?.[previousCount - 1]?.id || null) !== (nextMessages[nextMessages.length - 1]?.id || null);
                        const skipRender = options.quiet && isAudioPlaybackActive();
                        activeConversation = data.conversation;
                        activeConversation.messages = nextMessages;
                        setTab(activeTab);
                        conversationsPane.classList.add('d-none');
                        peoplePane.classList.add('d-none');
                        conversationPane.classList.remove('d-none');
                        conversationPane.classList.add('d-flex');
                        renderConversations();
                        if (!skipRender) renderConversationView({ scrollToLatest: options.quiet ? isMessagesNearBottom() : true });
                        drawer.classList.remove('d-none');
                        document.body.classList.add('school-chat-drawer-open');
                        launcher.setAttribute('aria-expanded', 'true');
                    } finally {
                        loadingConversation = false;
                    }
                };

                const startDirectChat = async (userId) => {
                    const data = await api(routes.create, {
                        method: 'POST',
                        body: JSON.stringify({
                            user_ids: [userId]
                        }),
                    });

                    await refreshData();
                    await openConversation(data.id);
                };

                const startGroupChat = async (userIds, title = '') => {
                    if (userIds.length < 2) {
                        showChatAlert('Select more staff', 'Please select at least 2 staff members for a group chat.', 'warning');
                        return;
                    }

                    const data = await api(routes.create, {
                        method: 'POST',
                        body: JSON.stringify({
                            user_ids: userIds,
                            title
                        }),
                    });

                    groupMode = false;
                    groupSelectedUserIds = new Set();
                    groupDraftTitle = '';
                    await refreshData();
                    await openConversation(data.id);
                    await showChatSuccess('Group chat created', 'The group chat is ready.');
                };

                const renameActiveGroup = async () => {
                    if (!activeConversationId || activeConversation?.type !== 'group') return;
                    const result = window.Swal
                        ? await window.Swal.fire({
                            icon: 'question',
                            title: 'Rename group',
                            input: 'text',
                            inputLabel: 'Group name',
                            inputValue: activeConversation.title || '',
                            inputAttributes: { maxlength: 120 },
                            showCancelButton: true,
                            confirmButtonText: 'Save',
                            cancelButtonText: 'Cancel',
                            confirmButtonColor: '#206bc4',
                            inputValidator: (value) => (!value || !value.trim() ? 'Enter a group name.' : undefined),
                        })
                        : { isConfirmed: true, value: window.prompt('Group name', activeConversation.title || '') };
                    if (!result.isConfirmed || result.value === null) return;
                    const nextTitle = String(result.value || '').trim();
                    if (!nextTitle) {
                        showChatAlert('Group name required', 'Enter a group name.', 'warning');
                        return;
                    }

                    activeConversation = await api(`${routes.chatBase}/${activeConversationId}`, {
                        method: 'PATCH',
                        body: JSON.stringify({ title: nextTitle }),
                    });
                    await refreshData();
                    await openConversation(activeConversationId);
                    await showChatSuccess('Group renamed', 'The group name has been updated.');
                };

                const showGroupActions = async () => {
                    if (!activeConversationId || activeConversation?.type !== 'group') return;
                    if (!window.Swal) {
                        await showGroupMembers(activeConversation);
                        return;
                    }
                    let selectedGroupAction = null;
                    await window.Swal.fire({
                        title: 'Group options',
                        html: renderGroupActions(activeConversation),
                        showConfirmButton: false,
                        showCloseButton: true,
                        customClass: { popup: 'school-chat-group-actions-swal' },
                        didOpen: (popup) => {
                            popup.querySelectorAll('[data-group-action]').forEach((button) => {
                                button.addEventListener('click', () => {
                                    selectedGroupAction = button.dataset.groupAction;
                                    window.Swal.close();
                                });
                            });
                        },
                    });
                    const action = selectedGroupAction;
                    if (action === 'view-members') await showGroupMembers(activeConversation);
                    if (action === 'rename') await renameActiveGroup();
                    if (action === 'members') showAddMembersPanel();
                    if (action === 'photo') groupPhotoFile?.click();
                    if (action === 'admins') showAdminsPanel();
                };

                const showAddMembersPanel = () => {
                    if (!activeConversationId || activeConversation?.type !== 'group') return;
                    groupMode = false;
                    groupAddMode = true;
                    groupAdminMode = false;
                    groupAddConversationId = activeConversationId;
                    groupSelectedUserIds = new Set();
                    setTab('people');
                    conversationsPane.classList.add('d-none');
                    conversationPane.classList.add('d-none');
                    conversationPane.classList.remove('d-flex');
                    peoplePane.classList.remove('d-none');
                    renderPeople();
                };

                const addMembersToActiveGroup = async (userIds) => {
                    if (!groupAddConversationId || !activeConversationId || userIds.length < 1) {
                        showChatAlert('Select a member', 'Please select at least one staff member.', 'warning');
                        return;
                    }

                    await api(`${routes.chatBase}/${groupAddConversationId}/members`, {
                        method: 'POST',
                        body: JSON.stringify({ user_ids: userIds }),
                    });

                    const conversationId = groupAddConversationId;
                    groupAddMode = false;
                    groupAddConversationId = null;
                    groupSelectedUserIds = new Set();
                    await refreshData();
                    await openConversation(conversationId);
                    await showChatSuccess('Members added', 'The selected members were added to the group.');
                };

                const showAdminsPanel = () => {
                    if (!activeConversationId || activeConversation?.type !== 'group' || !activeConversation.can_assign_group_admins) return;
                    groupMode = false;
                    groupAddMode = false;
                    groupAdminMode = true;
                    groupAddConversationId = activeConversationId;
                    groupSelectedUserIds = new Set((activeConversation.users || [])
                        .filter((user) => user.is_admin && !user.is_owner)
                        .map((user) => Number(user.id)));
                    setTab('people');
                    conversationsPane.classList.add('d-none');
                    conversationPane.classList.add('d-none');
                    conversationPane.classList.remove('d-flex');
                    peoplePane.classList.remove('d-none');
                    renderPeople();
                };

                const saveGroupAdmins = async (userIds) => {
                    if (!groupAddConversationId || !activeConversationId) return;
                    await api(`${routes.chatBase}/${groupAddConversationId}/admins`, {
                        method: 'POST',
                        body: JSON.stringify({ user_ids: userIds }),
                    });

                    const conversationId = groupAddConversationId;
                    groupAdminMode = false;
                    groupAddConversationId = null;
                    groupSelectedUserIds = new Set();
                    await refreshData();
                    await openConversation(conversationId);
                    await showChatSuccess('Admins updated', 'The group admins were updated.');
                };

                const uploadGroupPhoto = async (file) => {
                    if (!activeConversationId || !file) return;
                    const formData = new FormData();
                    formData.append('photo', file, file.name);
                    await postForm(`${routes.chatBase}/${activeConversationId}/photo`, formData);
                    await refreshData();
                    await openConversation(activeConversationId);
                    await showChatSuccess('Group photo updated', 'The group profile photo has been changed.');
                };

                const showDeleteError = async (message) => {
                    if (window.Swal) {
                        await window.Swal.fire({
                            icon: 'error',
                            title: 'Unable to delete',
                            text: message,
                            confirmButtonText: 'OK',
                        });
                        return;
                    }
                    alert(message);
                };

                const chooseDeleteScope = async (messageId, canDeleteForEveryone = false) => {
                    if (!messageId) return;
                    if (!window.Swal) {
                        const confirmed = window.confirm('Delete this message only from your chat?');
                        if (confirmed) await deleteMessage(messageId, 'me');
                        return;
                    }

                    const result = await window.Swal.fire({
                        icon: 'warning',
                        title: 'Delete message',
                        html: canDeleteForEveryone
                            ? '<div class="text-secondary">Choose how you want to delete this message.</div>'
                            : '<div class="text-secondary">This will remove the message only from your chat.</div>',
                        showCancelButton: true,
                        showDenyButton: canDeleteForEveryone,
                        confirmButtonText: '<i class="ti ti-trash me-1"></i> Delete only You',
                        denyButtonText: '<i class="ti ti-trash-x me-1"></i> Delete for everyone',
                        cancelButtonText: 'Cancel',
                        confirmButtonColor: '#d63939',
                        denyButtonColor: '#b42318',
                        cancelButtonColor: '#6c7a91',
                        reverseButtons: true,
                        customClass: {
                            popup: 'school-chat-delete-swal',
                            confirmButton: 'school-chat-delete-swal-confirm',
                            denyButton: 'school-chat-delete-swal-deny',
                        },
                    });

                    if (result.isConfirmed) await deleteMessage(messageId, 'me');
                    if (result.isDenied && canDeleteForEveryone) await deleteMessage(messageId, 'everyone');
                };

                const deleteMessage = async (messageId, scope = 'me') => {
                    await api(`${routes.chatBase}/messages/${messageId}`, {
                        method: 'DELETE',
                        body: JSON.stringify({ scope }),
                    });
                    await openConversation(activeConversationId, { quiet: true });
                    await refreshData();
                };

                const uploadVoiceNote = async (blob, durationSeconds, mimeType = 'audio/webm') => {
                    if (!activeConversationId) return;
                    const conversationId = activeConversationId;
                    const formData = new FormData();
                    const replyToken = replyController.appendTo(formData);
                    formData.append('audio', blob, `voice-note-${Date.now()}.${voiceExtension(mimeType)}`);
                    formData.append('duration_seconds', Math.max(1, Math.round(durationSeconds || 1)));
                    await postForm(`${routes.messagesBase}/${conversationId}/voice`, formData);
                    replyController.sent(replyToken);
                    if (activeConversationId === conversationId) await openConversation(conversationId);
                    await refreshData();
                };

                const toggleVoiceRecording = async () => {
                    if (!supportsVoiceRecording()) {
                        markVoiceRecordingUnavailable();
                        return;
                    }

                    if (mediaRecorder && mediaRecorder.state === 'recording') {
                        mediaRecorder.stop();
                        return;
                    }

                    if (!activeConversationId) return;
                    voiceChunks = [];
                    voiceStartedAt = Date.now();
                    const stream = await navigator.mediaDevices.getUserMedia({
                        audio: true,
                        video: false
                    });
                    voiceMimeType = preferredVoiceType();
                    mediaRecorder = new MediaRecorder(stream, voiceMimeType ? {
                        mimeType: voiceMimeType
                    } : undefined);
                    voiceMimeType = mediaRecorder.mimeType || voiceMimeType || 'audio/webm';
                    mediaRecorder.ondataavailable = (event) => {
                        if (event.data?.size) voiceChunks.push(event.data);
                    };
                    mediaRecorder.onstop = async () => {
                        setVoiceButtonSending();
                        try {
                            stream.getTracks().forEach((track) => track.stop());
                            const blob = new Blob(voiceChunks, {
                                type: voiceMimeType
                            });
                            const duration = (Date.now() - voiceStartedAt) / 1000;
                            if (!blob.size) throw new Error(
                                'No audio was recorded. Please allow microphone access and try again.'
                                );
                            await uploadVoiceNote(blob, duration, voiceMimeType);
                        } catch (error) {
                            alert(error.message || 'Unable to send voice message.');
                        } finally {
                            setVoiceButtonIdle();
                        }
                    };
                    mediaRecorder.start();
                    setVoiceButtonRecording();
                };

                const sendCallSignal = async (signalType, payload = {}) => {
                    if (!activeCall) return null;
                    return api(`${routes.callsBase}/${activeCall.id}/signals`, {
                        method: 'POST',
                        body: JSON.stringify({
                            signal_type: signalType,
                            payload
                        }),
                    });
                };

                const resetCallState = () => {
                    if (callResetting) return;
                    callResetting = true;
                    if (peerConnection) {
                        peerConnection.onicecandidate = null;
                        peerConnection.ontrack = null;
                        peerConnection.close();
                    }
                    if (localStream) {
                        localStream.getTracks().forEach((track) => track.stop());
                    }
                    peerConnection = null;
                    localStream = null;
                    activeCall = null;
                    processedSignalIds = new Set();
                    queuedIceCandidates = [];
                    callMuted = false;
                    callAcceptedBySelf = false;
                    remoteAudio.srcObject = null;
                    callPanel.classList.add('d-none');
                    callAcceptButton.classList.add('d-none');
                    callMuteButton.classList.add('d-none');
                    callMuteButton.innerHTML = '<i class="ti ti-microphone me-1"></i> Mute';
                    callResetting = false;
                };

                const showCallPanel = (call, mode = 'calling') => {
                    activeCall = call;
                    callAcceptedBySelf = mode !== 'incoming';
                    callPanel.classList.remove('d-none');
                    callAcceptButton.disabled = false;
                    callTitle.textContent = call.title || 'Voice Call';
                    callStatus.textContent = mode === 'incoming' ?
                        'Incoming voice call...' :
                        (call.status === 'active' ? 'Connected' : 'Calling...');
                    callAcceptButton.classList.toggle('d-none', mode !== 'incoming');
                    callMuteButton.classList.toggle('d-none', mode === 'incoming');
                    callEndButton.innerHTML = mode === 'incoming' ?
                        '<i class="ti ti-phone-off me-1"></i> Decline' :
                        '<i class="ti ti-phone-off me-1"></i> End';
                };

                const setupPeerConnection = async () => {
                    if (peerConnection) return peerConnection;
                    localStream = await navigator.mediaDevices.getUserMedia({
                        audio: true,
                        video: false
                    });
                    peerConnection = new RTCPeerConnection({
                        iceServers: [{
                                urls: 'stun:stun.l.google.com:19302'
                            },
                            {
                                urls: 'stun:stun1.l.google.com:19302'
                            },
                        ],
                    });
                    localStream.getTracks().forEach((track) => peerConnection.addTrack(track, localStream));
                    peerConnection.ontrack = (event) => {
                        remoteAudio.srcObject = event.streams[0];
                    };
                    peerConnection.onicecandidate = (event) => {
                        if (event.candidate) {
                            sendCallSignal('ice', event.candidate.toJSON()).catch(() => {});
                        }
                    };
                    peerConnection.onconnectionstatechange = () => {
                        if (!peerConnection || !activeCall) return;
                        if (peerConnection.connectionState === 'connected') {
                            callStatus.textContent = 'Connected';
                            callMuteButton.classList.remove('d-none');
                            remoteAudio.play?.().catch(() => {});
                        }
                        if (peerConnection.connectionState === 'connecting') {
                            callStatus.textContent = 'Connecting...';
                        }
                        if (peerConnection.connectionState === 'failed') {
                            callStatus.textContent = 'Connection failed. Please end and call again.';
                        }
                    };
                    peerConnection.oniceconnectionstatechange = () => {
                        if (!peerConnection || !activeCall) return;
                        if (peerConnection.iceConnectionState === 'connected' || peerConnection.iceConnectionState === 'completed') {
                            callStatus.textContent = 'Connected';
                            callMuteButton.classList.remove('d-none');
                            remoteAudio.play?.().catch(() => {});
                        }
                        if (peerConnection.iceConnectionState === 'disconnected') {
                            callStatus.textContent = 'Reconnecting...';
                        }
                    };
                    return peerConnection;
                };

                const flushQueuedIce = async () => {
                    if (!peerConnection?.remoteDescription) return;
                    while (queuedIceCandidates.length) {
                        const candidate = queuedIceCandidates.shift();
                        try {
                            await peerConnection.addIceCandidate(new RTCIceCandidate(candidate));
                        } catch (error) {
                            // Ignore candidates that arrive too early for a particular browser.
                        }
                    }
                };

                const processCallSignal = async (signal) => {
                    if (!activeCall || processedSignalIds.has(signal.id) || signal.user_id === currentUserId)
                        return;
                    if (signal.signal_type === 'offer' && !callAcceptedBySelf) return;
                    processedSignalIds.add(signal.id);

                    if (signal.signal_type === 'accept') {
                        callStatus.textContent = 'Connecting...';
                        callMuteButton.classList.remove('d-none');
                    }

                    if (signal.signal_type === 'offer') {
                        await setupPeerConnection();
                        await peerConnection.setRemoteDescription(new RTCSessionDescription(signal.payload));
                        const answer = await peerConnection.createAnswer();
                        await peerConnection.setLocalDescription(answer);
                        await sendCallSignal('answer', answer);
                        await flushQueuedIce();
                    }

                    if (signal.signal_type === 'answer' && peerConnection && !peerConnection
                        .currentRemoteDescription) {
                        await peerConnection.setRemoteDescription(new RTCSessionDescription(signal.payload));
                        await flushQueuedIce();
                        callStatus.textContent = 'Connected';
                        callMuteButton.classList.remove('d-none');
                        remoteAudio.play?.().catch(() => {});
                    }

                    if (signal.signal_type === 'ice') {
                        if (!peerConnection?.remoteDescription) {
                            queuedIceCandidates.push(signal.payload);
                            return;
                        }
                        await peerConnection.addIceCandidate(new RTCIceCandidate(signal.payload)).catch(
                        () => {});
                    }

                    if (['reject', 'hangup', 'leave'].includes(signal.signal_type)) {
                        resetCallState();
                    }
                };

                const refreshActiveCall = async () => {
                    if (!activeCall) return;
                    const data = await api(`${routes.callsBase}/${activeCall.id}/signals`);
                    activeCall = data.call;
                    if (['ended', 'declined', 'missed'].includes(activeCall.status)) {
                        resetCallState();
                        return;
                    }
                    for (const signal of (data.signals || [])) {
                        await processCallSignal(signal);
                    }
                };

                const startVoiceCall = async () => {
                    if (!activeConversationId || activeConversation?.type !== 'direct') {
                        alert('Live voice call is available for direct staff chat first.');
                        return;
                    }

                    if (!supportsLiveCall()) {
                        markLiveCallUnavailable();
                        return;
                    }

                    const call = await api(`${routes.messagesBase}/${activeConversationId}/call`, {
                        method: 'POST',
                        body: JSON.stringify({
                            call_type: 'audio'
                        }),
                    });
                    showCallPanel(call, 'calling');
                    await setupPeerConnection();
                    const offer = await peerConnection.createOffer();
                    await peerConnection.setLocalDescription(offer);
                    await sendCallSignal('offer', offer);
                };

                const acceptIncomingCall = async () => {
                    if (!activeCall) return;
                    callAcceptedBySelf = true;
                    callAcceptButton.disabled = true;
                    showCallPanel(activeCall, 'active');
                    callStatus.textContent = 'Allow microphone to answer...';
                    try {
                        await setupPeerConnection();
                        callStatus.textContent = 'Connecting...';
                        await sendCallSignal('accept');
                        await refreshActiveCall();
                    } catch (error) {
                        callAcceptedBySelf = false;
                        callAcceptButton.disabled = false;
                        throw error;
                    }
                };

                const endCurrentCall = async () => {
                    if (activeCall) {
                        await sendCallSignal(callAcceptButton.classList.contains('d-none') ? 'hangup' :
                            'reject').catch(() => {});
                    }
                    resetCallState();
                };

                const toggleMute = () => {
                    if (!localStream) return;
                    callMuted = !callMuted;
                    localStream.getAudioTracks().forEach((track) => {
                        track.enabled = !callMuted;
                    });
                    callMuteButton.innerHTML = callMuted ?
                        '<i class="ti ti-microphone-off me-1"></i> Unmute' :
                        '<i class="ti ti-microphone me-1"></i> Mute';
                };

                const checkIncomingCalls = async () => {
                    if (activeCall) return;
                    const data = await api(routes.callsPending);
                    const incoming = (data.calls || []).find((call) => call.status === 'ringing' && !call
                        .is_caller);
                    if (incoming) {
                        showCallPanel(incoming, 'incoming');
                    }
                };

                const refreshData = async () => {
                    try {
                        await api(routes.heartbeat, { method: 'POST' }).catch(() => {});
                        const [conversationData, usersData, unreadData] = await Promise.all([
                            api(routes.conversations),
                            api(routes.users),
                            api(routes.unread),
                        ]);

                        conversations = conversationData || [];
                        users = usersData || [];
                        renderLauncherBadge(unreadData.unread || 0);
                        if (!activeConversationId) {
                            renderConversations();
                            renderPeople();
                        } else if (activeTab === 'conversations') {
                            renderConversations();
                        } else {
                            renderPeople();
                        }
                    } catch (error) {
                        // Keep the widget usable even if one request fails briefly.
                    }
                };

                const openDrawer = async () => {
                    drawer.classList.remove('d-none');
                    document.body.classList.add('school-chat-drawer-open');
                    launcher.setAttribute('aria-expanded', 'true');
                    await refreshData();
                    if (activeConversationId && !conversationPane.classList.contains('d-none')) {
                        await openConversation(activeConversationId);
                    }
                };

                const closeDrawer = () => {
                    drawer.classList.add('d-none');
                    document.body.classList.remove('school-chat-drawer-open');
                    launcher.setAttribute('aria-expanded', 'false');
                };

                launcher.addEventListener('pointerdown', (event) => {
                    if (event.button !== undefined && event.button !== 0) return;
                    const rect = launcher.getBoundingClientRect();
                    launcherDrag = {
                        pointerId: event.pointerId,
                        offsetX: event.clientX - rect.left,
                        offsetY: event.clientY - rect.top,
                        startX: event.clientX,
                        startY: event.clientY,
                        moved: false,
                    };
                    launcher.classList.add('dragging');
                    launcher.setPointerCapture(event.pointerId);
                });

                launcher.addEventListener('pointermove', (event) => {
                    if (!launcherDrag || launcherDrag.pointerId !== event.pointerId) return;
                    const deltaX = Math.abs(event.clientX - launcherDrag.startX);
                    const deltaY = Math.abs(event.clientY - launcherDrag.startY);
                    if (deltaX > 4 || deltaY > 4) launcherDrag.moved = true;
                    if (!launcherDrag.moved) return;

                    const width = launcher.offsetWidth || 56;
                    const height = launcher.offsetHeight || 56;
                    const left = clamp(event.clientX - launcherDrag.offsetX, 12, window.innerWidth - width -
                    12);
                    const top = clamp(event.clientY - launcherDrag.offsetY, 12, window.innerHeight - height -
                        12);
                    launcher.style.setProperty('position', 'fixed', 'important');
                    launcher.style.setProperty('left', `${left}px`, 'important');
                    launcher.style.setProperty('top', `${top}px`, 'important');
                    launcher.style.setProperty('right', 'auto', 'important');
                    launcher.style.setProperty('bottom', 'auto', 'important');
                });

                launcher.addEventListener('pointerup', (event) => {
                    if (!launcherDrag || launcherDrag.pointerId !== event.pointerId) return;
                    launcher.classList.remove('dragging');
                    try {
                        launcher.releasePointerCapture(event.pointerId);
                    } catch (error) {}
                    if (launcherDrag.moved) {
                        suppressLauncherClick = true;
                        window.setTimeout(() => {
                            suppressLauncherClick = false;
                        }, 0);
                    } else {
                        suppressLauncherClick = false;
                    }
                    launcherDrag = null;
                });

                launcher.addEventListener('pointercancel', () => {
                    launcher.classList.remove('dragging');
                    launcherDrag = null;
                });

                launcher.addEventListener('click', async () => {
                    if (suppressLauncherClick) return;
                    if (drawer.classList.contains('d-none')) {
                        await openDrawer();
                    } else {
                        closeDrawer();
                    }
                });

                minimize.addEventListener('click', closeDrawer);
                conversationMinimize.addEventListener('click', closeDrawer);

                backButton.addEventListener('click', () => {
                    replyController.clear();
                    clearAttachment();
                    activeConversationId = null;
                    activeConversation = null;
                    groupAddMode = false;
                    groupAdminMode = false;
                    groupAddConversationId = null;
                    conversationPane.classList.add('d-none');
                    conversationPane.classList.remove('d-flex');
                    setTab(activeTab);
                    if (activeTab === 'conversations') {
                        renderConversations();
                    } else {
                        renderPeople();
                    }
                });

                newGroupButton?.addEventListener('click', () => {
                    replyController.clear();
                    clearAttachment();
                    groupMode = true;
                    groupAddMode = false;
                    groupAdminMode = false;
                    groupAddConversationId = null;
                    groupSelectedUserIds = new Set();
                    groupDraftTitle = '';
                    activeConversationId = null;
                    activeConversation = null;
                    conversationPane.classList.add('d-none');
                    conversationPane.classList.remove('d-flex');
                    setTab('people');
                    renderPeople();
                });

                tabButtons.forEach((button) => {
                    button.addEventListener('click', () => {
                        setTab(button.dataset.schoolChatTab);
                        if (activeConversationId) return;
                        if (activeTab === 'conversations') {
                            renderConversations();
                        } else {
                            renderPeople();
                        }
                    });
                });

                renameGroupButton?.addEventListener('click', () => renameActiveGroup().catch((error) => showChatAlert('Unable to rename group chat', error.message || 'Please try again.', 'error')));
                addGroupMembersButton?.addEventListener('click', showAddMembersPanel);
                groupAdminsButton?.addEventListener('click', showAdminsPanel);
                groupMenuButton?.addEventListener('click', () => showGroupActions().catch((error) => showChatAlert('Unable to open group options', error.message || 'Please try again.', 'error')));
                groupPhotoButton?.addEventListener('click', () => groupPhotoFile?.click());
                groupPhotoFile?.addEventListener('change', () => {
                    const file = groupPhotoFile.files?.[0];
                    if (!file) return;
                    uploadGroupPhoto(file).catch((error) => showChatAlert('Unable to upload group photo', error.message || 'Please try again.', 'error')).finally(() => {
                        groupPhotoFile.value = '';
                    });
                });

                search.addEventListener('input', () => {
                    if (activeConversationId) return;
                    if (activeTab === 'conversations') {
                        renderConversations();
                    } else {
                        renderPeople();
                    }
                });

                const clearAttachment = () => {
                    if (attachmentPreviewUrl) URL.revokeObjectURL(attachmentPreviewUrl);
                    attachmentPreviewUrl = null;
                    selectedAttachment = null;
                    fileInput.value = '';
                    attachmentPreview.classList.add('d-none');
                    attachmentPreview.innerHTML = '';
                };

                const renderAttachmentPreview = (file) => {
                    const isImage = file.type.startsWith('image/');
                    if (attachmentPreviewUrl) URL.revokeObjectURL(attachmentPreviewUrl);
                    attachmentPreviewUrl = isImage ? URL.createObjectURL(file) : null;
                    attachmentPreview.innerHTML =
                        `${isImage ? `<img src="${attachmentPreviewUrl}" alt="Attachment preview">` : '<i class="ti ti-file-description fs-2 text-primary"></i>'}<span class="file-name text-truncate">${esc(file.name)}<small class="d-block text-secondary">${(file.size / 1024 / 1024).toFixed(2)} MB</small></span><button type="button" class="btn btn-sm btn-outline-secondary" id="school-chat-remove-file" title="Remove attachment"><i class="ti ti-x"></i></button>`;
                    attachmentPreview.classList.remove('d-none');
                    document.getElementById('school-chat-remove-file').addEventListener('click', clearAttachment);
                };
                const selectAttachment = (file) => {
                    const prepared = prepareChatAttachment(file);
                    if (prepared.error) {
                        fileInput.value = '';
                        showChatAlert('Unable to attach file', prepared.error, 'warning');
                        return;
                    }
                    selectedAttachment = prepared.file;
                    renderAttachmentPreview(prepared.file);
                    input.focus();
                };
                bindChatAttachmentPaste(form, {
                    enabled: () => Boolean(activeConversationId),
                    selectFile: selectAttachment,
                    onError: (text) => showChatAlert('Unable to attach file', text, 'warning'),
                });
                bindChatImageEditor(messagesBox, {
                    getConversationId: () => activeConversationId,
                    onAccept: selectAttachment,
                    getComposer: () => input,
                    hasAttachment: () => Boolean(selectedAttachment),
                });

                // Use Unicode escapes so emoji remain valid regardless of the
                // source-file encoding used by the server/editor.
                const emojis = [
                    0x1F600, 0x1F603, 0x1F604, 0x1F601, 0x1F602, 0x1F923,
                    0x1F60A, 0x1F60D, 0x1F970, 0x1F618, 0x1F60E, 0x1F914,
                    0x1F622, 0x1F62D, 0x1F621, 0x1F44D, 0x1F44F, 0x1F64F,
                    0x2764, 0x1F4AF, 0x1F389, 0x2705, 0x2B50, 0x1F525,
                    0x1F4A1, 0x1F4DA, 0x1F4CE, 0x1F609, 0x1F44C, 0x1F44B,
                    0x2728, 0x1F91D,
                ].map((code) => String.fromCodePoint(code));
                emojiGrid.innerHTML = emojis.map((emoji) =>
                    `<button type="button" class="chat-mini-emoji" data-emoji="${emoji}">${emoji}</button>`).join(
                    '');
                emojiGrid.querySelectorAll('[data-emoji]').forEach((button) => button.addEventListener('click', () => {
                    const start = input.selectionStart ?? input.value.length;
                    const end = input.selectionEnd ?? input.value.length;
                    input.value =
                        `${input.value.slice(0, start)}${button.dataset.emoji}${input.value.slice(end)}`;
                    input.focus();
                    input.selectionStart = input.selectionEnd = start + button.dataset.emoji.length;
                    composerResize.refresh();
                }));
                moreActionsButton.addEventListener('click', () => {
                    const isHidden = actionsMenu.classList.toggle('d-none');
                    moreActionsButton.setAttribute('aria-expanded', String(!isHidden));
                    moreActionsButton.querySelector('i').classList.toggle('ti-plus', isHidden);
                    moreActionsButton.querySelector('i').classList.toggle('ti-x', !isHidden);
                });
                emojiButton.addEventListener('click', () => emojiPicker.classList.toggle('d-none'));
                attachButton.addEventListener('click', () => fileInput.click());
                fileInput.addEventListener('change', () => {
                    const file = fileInput.files?.[0];
                    if (!file) return;
                    selectAttachment(file);
                });

                let sendingMessage = false;
                bindChatComposerKeyboard(input, form);
                form.addEventListener('submit', async (event) => {
                    event.preventDefault();
                    const message = input.value.trim();
                    if (sendingMessage || (!message && !selectedAttachment) || !activeConversationId) return;
                    const conversationId = activeConversationId;
                    const draftText = input.value;
                    const attachment = selectedAttachment;
                    const formData = new FormData();
                    const replyToken = replyController.appendTo(formData);
                    if (message) formData.append('message', message);
                    if (selectedAttachment) formData.append('attachment', selectedAttachment,
                        selectedAttachment.name);
                    sendingMessage = true;
                    try {
                        await postForm(`${routes.messagesBase}/${conversationId}/messages`, formData);
                        replyController.sent(replyToken);
                        if (activeConversationId === conversationId) {
                            if (input.value === draftText) {
                                input.value = '';
                                composerResize.refresh();
                            }
                            if (selectedAttachment === attachment) clearAttachment();
                            emojiPicker.classList.add('d-none');
                            await openConversation(conversationId);
                        }
                        await refreshData();
                    } catch (error) {
                        await showChatAlert('Unable to send message', error.message || 'Please try again.', 'error');
                    } finally {
                        sendingMessage = false;
                    }
                });

                callStartButton.addEventListener('click', () => startVoiceCall().catch((error) => alert(error.message ||
                    'Unable to start the voice call.')));
                recordVoiceButton.addEventListener('click', () => toggleVoiceRecording().catch((error) => {
                    console.warn(error?.message || 'Unable to record voice message.');
                    setVoiceButtonIdle();
                }));
                callAcceptButton.addEventListener('click', () => acceptIncomingCall().catch((error) => alert(error
                    .message || 'Unable to accept the call.')));
                callEndButton.addEventListener('click', () => endCurrentCall().catch(() => resetCallState()));
                callMuteButton.addEventListener('click', toggleMute);

                startBackgroundPolling(async () => {
                    if (drawer.classList.contains('d-none')) return;
                    try {
                        const unreadData = await api(routes.unread);
                        renderLauncherBadge(unreadData.unread || 0);
                        const conversationsData = await api(routes.conversations);
                        conversations = conversationsData || [];
                        users = await api(routes.users);

                        if (!activeConversationId) {
                            renderConversations();
                            if (activeTab === 'people') renderPeople();
                        } else {
                            const current = conversations.find((conversation) => conversation.id ===
                                activeConversationId);
                            if (current) {
                                const data = await api(
                                    `${routes.messagesBase}/${activeConversationId}/messages`);
                                const nextMessages = data.messages || [];
                                const previousCount = activeConversation?.messages?.length || 0;
                                const latestChanged = (activeConversation?.messages?.[previousCount - 1]?.id || null) !== (nextMessages[nextMessages.length - 1]?.id || null);
                                const skipRender = isAudioPlaybackActive();
                                activeConversation = data.conversation;
                                activeConversation.messages = nextMessages;
                                if (!skipRender) renderConversationView({ scrollToLatest: isMessagesNearBottom() });
                            }
                        }
                    } catch (error) {
                        // Keep the drawer quiet if the connection blips.
                    }
                }, {interval: 10000, hiddenInterval: 60000});

                // Active call signaling keeps its fast interval, including in background tabs.
                startBackgroundPolling(refreshActiveCall, {interval: 2000, hiddenInterval: 2000});
                startBackgroundPolling(checkIncomingCalls, {interval: 15000, hiddenInterval: 60000});
                api(routes.heartbeat, { method: 'POST' }).catch(() => {});
                startBackgroundPolling(() => api(routes.heartbeat, {method: 'POST'}), {interval: 60000, hiddenInterval: 120000});
                window.addEventListener('resize', dockLauncher);

                setTab('conversations');
                const openNotificationChat = async () => {
                    try {
                        const id = Number(widget.dataset.initialConversation || 0);
                        if (Number.isSafeInteger(id) && id > 0) {
                            await openConversation(id);
                            // Populate the Back-to-chats list without delaying the conversation.
                            await refreshData();
                        } else await openDrawer();
                    } catch (error) {
                        activeConversationId = null;
                        activeConversation = null;
                        conversationPane.classList.add('d-none');
                        conversationPane.classList.remove('d-flex');
                        setTab('conversations');
                        await openDrawer();
                        await showChatAlert('Unable to open conversation', error.message || 'Choose a conversation from the chat list.', 'error');
                    }
                };
                document.getElementById('chat-open-notification')?.addEventListener('click', openNotificationChat);
                if (widget.dataset.openOnLoad === 'true') openNotificationChat();
            });
