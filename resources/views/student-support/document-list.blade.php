<div class="sd-document-list">
@forelse($case->documents as $document)
    @php
        $extension=strtolower(pathinfo($document->name,PATHINFO_EXTENSION));
        $isPdf=$document->mime==='application/pdf'||$extension==='pdf';
        $isWord=in_array($extension,['doc','docx'],true)||in_array($document->mime,['application/msword','application/vnd.openxmlformats-officedocument.wordprocessingml.document'],true);
        $isImage=str_starts_with($document->mime??'','image/')||in_array($extension,['jpg','jpeg','png','webp','gif','bmp'],true);
        [$fileIcon,$fileLabel]=$isPdf?['ti-file-type-pdf','PDF']:($isWord?['ti-brand-word','Microsoft Word']:($isImage?['ti-photo','Image']:['ti-file-description','Document']));
    @endphp
    <div class="sd-document-card">
        <span class="sd-document-file-icon" title="{{ $fileLabel }}"><i class="ti {{ $fileIcon }}" aria-hidden="true"></i></span>
        <div class="sd-document-info"><a href="{{ route('student-discipline.documents.view',$document) }}" target="_blank" rel="noopener" title="View {{ $document->name }}">{{ $document->name }}</a><small>{{ number_format($document->size/1024) }} KB &middot; {{ $fileLabel }}</small></div>
        <div class="sd-document-actions">
            <a class="sd-document-action sd-document-view" href="{{ route('student-discipline.documents.view',$document) }}" target="_blank" rel="noopener" title="View document" aria-label="View {{ $document->name }} (opens in a new tab)"><i class="ti ti-eye" aria-hidden="true"></i></a>
            <a class="sd-document-action sd-document-download" href="{{ route('student-discipline.documents.download',$document) }}" title="Download document" aria-label="Download {{ $document->name }}"><i class="ti ti-download" aria-hidden="true"></i></a>
        </div>
    </div>
@empty
    <p class="text-secondary">No documents uploaded.</p>
@endforelse
</div>
