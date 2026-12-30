<x-layouts.admin title="Moderation policy">
    <div class="page-intro"><div><h1>Moderation policy</h1></div></div>
    <x-admin-moderation-navigation/>
    @if($profileReviews->total())
        <section class="panel form-stack" id="profile-reviews">
            <h2>Profile review ({{ $profileReviews->total() }})</h2>
            @foreach($profileReviews as $review)
                <article class="item-row">
                    <div>
                        <h3>{{ \App\Support\ProfilePublicationReviews::LABELS[$review->kind] }} #{{ $review->subject_id }}</h3>
                        @if($review->kind === 'avatar')
                            <img src="/admin/publication-policy/profiles/{{ $review->id }}/photo" alt="Submitted profile picture" width="96" height="96" loading="lazy">
                        @else
                            <dl>
                                @foreach(\App\Support\ProfilePublicationReviews::payload($review) as $field => $value)
                                    <dt>{{ ucfirst(str_replace('_', ' ', $field)) }}</dt><dd class="prose-text">{{ $value ?? 'Removed' }}</dd>
                                @endforeach
                            </dl>
                        @endif
                    </div>
                    <form method="post" action="/admin/publication-policy/profiles/{{ $review->id }}">@csrf
                        <button class="button button-primary" name="decision" value="approved">Approve</button>
                        <button class="button button-outline" name="decision" value="rejected">Reject</button>
                    </form>
                </article>
            @endforeach
            {{ $profileReviews->links() }}
        </section>
    @endif
    <form class="panel form-stack" method="post" action="/admin/publication-policy">@csrf
        <input type="hidden" name="configuration_version" value="{{ \App\Support\NetworkSettings::stateVersion($state) }}">
        @foreach(\App\Support\PublicationPolicy::TYPES as $type => $label)
            <fieldset class="form-grid">
                <legend>{{ $label }}</legend>
                @foreach(\App\Support\PublicationPolicy::ACTIONS as $action => $actionLabel)
                    @php($key = \App\Support\PublicationPolicy::key($type, $action))
                    @if(array_key_exists($key, \App\Support\PublicationPolicy::fields()))
                        <label>{{ $actionLabel }}
                            <select name="policy[{{ $key }}]">
                                @php($mode = old('policy.'.$key, \App\Support\PublicationPolicy::selection($draft, $type, $action)))
                                @if($action !== 'create')<option value="inherit" @selected($mode === 'inherit')>Same as new</option>@endif
                                @foreach(\App\Support\PublicationPolicy::MODES as $value => $option)
                                    <option value="{{ $value }}" @selected($mode === $value)>{{ $option }}</option>
                                @endforeach
                            </select>
                        </label>
                    @endif
                @endforeach
            </fieldset>
        @endforeach
        <label class="checkbox-line"><input type="checkbox" name="confirm_policy" value="1" required> Confirm policy changes</label>
        <button class="button button-primary">Save moderation policy</button>
    </form>
</x-layouts.admin>
