<details class="dashboard-theme-picker mb-3" data-dashboard-theme-picker>
    <summary><span><i class="ti ti-palette" aria-hidden="true"></i>Dashboard Theme <strong data-dashboard-theme-name>{{ ($dashboardThemes??\App\Support\DashboardThemes::catalog())[$dashboardTheme??'classic']['name'] }}</strong></span><i class="ti ti-chevron-down" aria-hidden="true"></i></summary>
    <form method="post" action="{{ route('dashboard.theme.save') }}" data-dashboard-theme-form>
        @csrf
        <input type="hidden" name="academic_year_id" value="{{ $selectedAcademicYearId }}">
        <input type="hidden" name="campus_id" value="{{ $selectedCampusId }}">
        <input type="hidden" name="period_type" value="{{ $selectedPeriodType }}">
        <fieldset><legend class="visually-hidden">Choose your dashboard theme</legend>
            <div class="dashboard-theme-options">
            @foreach(($dashboardThemes??\App\Support\DashboardThemes::catalog()) as $themeId=>$theme)
                <label class="dashboard-theme-choice">
                    <input type="radio" name="theme" value="{{ $themeId }}" @checked(($dashboardTheme??'classic')===$themeId) data-theme-name="{{ $theme['name'] }}">
                    <span class="dashboard-theme-choice-content">
                        <span class="dashboard-theme-sample sample-{{ $themeId }}" aria-hidden="true"><span class="sample-stat"><i></i><b>128</b></span><span class="sample-stat"><i></i><b>96</b></span><span class="sample-chart"><i></i><i></i><i></i><i></i></span></span>
                        <span class="dashboard-theme-choice-title"><i class="ti {{ $theme['icon'] }}" aria-hidden="true"></i>{{ $theme['name'] }}<i class="ti ti-circle-check theme-selected-icon" aria-hidden="true"></i></span>
                        <span class="dashboard-theme-description">{{ $theme['description'] }}</span>
                    </span>
                </label>
            @endforeach
            </div>
        </fieldset>
        <div class="dashboard-theme-picker-footer"><span>Preview a theme, then save it for your account.</span><button type="submit" class="btn btn-primary"><i class="ti ti-device-floppy" aria-hidden="true"></i>Save Theme</button></div>
    </form>
</details>
