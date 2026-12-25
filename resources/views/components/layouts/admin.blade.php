@props(['title'])
<x-layouts.site :title="$title.' | Network administration'">
    <?php
        $groups = \App\Support\AdminNavigation::groups(auth()->user());
        $active = \App\Support\AdminNavigation::active($groups, request()->path());
    ?>
    <div class="container page-shell admin-workspace">
        <div class="admin-workspace-head"><div><strong>Administration</strong></div><span class="admin-workspace-mode"><x-icon name="shield" size="16"/> {{ config('network.prelaunch') ? 'Private prelaunch' : 'Network operations' }}</span><a class="text-link" href="/">View website</a></div>
        <div class="admin-shell">
            <nav class="admin-nav panel" aria-label="Network administration">
                <details class="admin-nav-disclosure" open>
                    <summary>Administration sections <x-icon name="chevron-down" size="18"/></summary>
                    <div class="admin-nav-search" data-admin-search hidden>
                        <label for="admin-section-search" class="sr-only">Find a section</label>
                        <div class="admin-nav-search-field"><x-icon name="search" size="17"/><input id="admin-section-search" type="search" maxlength="80" placeholder="Find a section" autocomplete="off"></div>
                        <p class="field-note" data-admin-search-empty hidden>No matching sections.</p>
                    </div>
                    <div class="admin-nav-links">
                        @foreach($groups as $group => $links)
                            <details class="admin-nav-group" @if(in_array($group, ['Workspace', 'Content management'], true) || in_array($active, array_column($links, 0), true)) open @endif>
                                <summary><span>{{ $group }}</span><x-icon name="chevron-down" size="16"/></summary>
                                <div class="admin-nav-group-items">
                                    @foreach($links as [$href, $label, $icon])
                                        <a href="{{ $href }}" @if($active === $href) aria-current="page" @endif><x-icon :name="$icon" size="17"/><span>{{ $label }}</span></a>
                                    @endforeach
                                </div>
                            </details>
                        @endforeach
                    </div>
                </details>
            </nav>
            <section class="admin-workspace-content" aria-label="{{ $title }}">{{ $slot }}</section>
        </div>
    </div>
</x-layouts.site>
