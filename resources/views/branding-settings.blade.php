@extends('layouts.app')

@section('title', 'BRANDING SETTINGS')

@section('content')
    <div class="row row-cards">
        <div class="col-12">
            <form class="card branding-settings-card" method="POST" action="{{ route('branding-settings.save') }}" enctype="multipart/form-data">
                @csrf
                <div class="card-header">
                    <h3 class="card-title">BRANDING SETTINGS</h3>
                </div>
                <div class="card-body">
                    @if (session('success'))
                        <div class="alert alert-success">{{ session('success') }}</div>
                    @endif
                    @if ($errors->any())
                        <div class="alert alert-danger">{{ $errors->first() }}</div>
                    @endif
                    <div class="row g-4">
                        @foreach ([['sidebar_logo', 'Dark Sidebar Logo', 'sidebar_logo_path', 'image/*,.svg'], ['light_sidebar_logo', 'White Sidebar Logo', 'light_sidebar_logo_path', 'image/*,.svg'], ['gep_sidebar_logo', 'GEP Dark Sidebar Logo', 'gep_sidebar_logo_path', 'image/*,.svg'], ['gep_light_sidebar_logo', 'GEP White Sidebar Logo', 'gep_light_sidebar_logo_path', 'image/*,.svg'], ['login_logo', 'Login Logo', 'login_logo_path', 'image/*,.svg'], ['shortcut_icon', 'Mobile Shortcut Icon', 'shortcut_icon_path', 'image/*,.svg'], ['favicon', 'Favicon', 'favicon_path', 'image/*,.ico,.svg'], ['footer_logo', 'Footer Logo', 'footer_logo_path', 'image/*,.svg'], ['report_logo_1', 'School Logo 1', 'report_logo_1_path', 'image/*,.svg'], ['report_logo_2', 'School Logo 2', 'report_logo_2_path', 'image/*,.svg'], ['gep_report_logo', 'GEP Report Logo', 'gep_report_logo_path', 'image/*,.svg']] as [$field, $label, $path, $accept])
                            <div class="col-md-4">
                                <div class="logo-upload-row d-flex align-items-stretch gap-3">
                                    <div class="logo-dropzone branding-dropzone flex-fill" data-branding-dropzone="{{ $field }}"
                                        tabindex="0">
                                        <i class="ti ti-cloud-upload logo-dropzone-icon"></i>
                                        <div class="branding-dropzone-copy">
                                            <strong>Drag and drop {{ str_replace('gep', 'GEP', strtolower($label)) }} here</strong>
                                            <div class="text-secondary">or click to choose a file</div>
                                        </div>
                                        <input type="file" name="{{ $field }}" id="{{ $field }}"
                                            class="d-none" accept="{{ $accept }}">
                                        <div class="branding-preview-label">Preview Photo</div>
                                        <div class="branding-preview-wrap {{ $branding->{$path} ? '' : 'd-none' }}"
                                            data-branding-preview-wrap="{{ $field }}">
                                            <img src="{{ $branding->{$path} ? asset('storage/' . $branding->{$path}) : '#' }}"
                                                alt="{{ $label }} preview"
                                                data-branding-preview="{{ $field }}">
                                        </div>
                                    </div>
                                </div>
                                @if ($branding->{$path})
                                    <label class="form-check mt-2"><input type="checkbox" name="remove_{{ $field }}"
                                            value="1" class="form-check-input"><span
                                            class="form-check-label text-danger">Remove current
                                            {{ str_replace('gep', 'GEP', strtolower($label)) }}</span></label>
                                @endif
                                <div class="text-secondary small mt-2">
                                    @if ($field === 'sidebar_logo')
                                        Used for dark, navy, and theme-colored sidebars.
                                    @elseif ($field === 'light_sidebar_logo')
                                        Used when Sidebar Color is Light and the system is in light mode.
                                    @elseif ($field === 'gep_sidebar_logo')
                                        Used for dark, navy, and theme-colored GEP sidebars.
                                    @elseif ($field === 'gep_light_sidebar_logo')
                                        Used when the GEP sidebar color is Light and the system is in light mode.
                                    @elseif ($field === 'gep_report_logo')
                                        Used for GEP report printouts, PDF and Excel exports. PNG with a transparent background is recommended.
                                    @else
                                        Upload a new image to replace the current one.
                                    @endif
                                </div>
                            </div>
                        @endforeach
                        <div class="col-12">
                            <label class="form-label">Footer Text</label>
                            <input name="footer_text" class="form-control" maxlength="255"
                                value="{{ old('footer_text', $branding->footer_text) }}"
                                placeholder="All rights reserved.">
                        </div>
                    </div>
                </div>
                <div class="card-footer text-end"><button class="btn btn-primary">Save Branding</button></div>
            </form>
        </div>
    </div>
@endsection
@vite('resources/js/brandingSettings.js')
@vite('resources/css/pages/branding-settings.css')

