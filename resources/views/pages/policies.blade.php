<x-layouts.site title="Community policies" description="CanadaMB community rules, reporting, appeals and privacy information.">
    <div class="container page-shell listing-editor policy-page">
        <div class="page-intro"><div><p class="section-label">CanadaMB network</p><h1>Community policies</h1><p>These rules apply across CanadaMB and its community websites. <a class="text-link" href="{{ \App\Support\LaunchTerms::PATH }}">Read the Terms of Service</a>.</p></div></div>
        <section class="panel form-stack"><h2>Using the community</h2><p>Use accurate information, keep your account secure and post only material you have the right to share. Participating sites may show your published posts and listings. Listings, businesses, jobs and events are contributed by users; check claims and arrangements yourself. The site does not guarantee a contributor or transaction.</p></section>
        <section class="panel form-stack"><h2>What you can post</h2><p>No harassment, threats, discrimination, impersonation, scams, spam, malicious links, exploitation or sharing another person's private information without authority. Do not bypass moderation restrictions. Job and housing ads must comply with applicable Manitoba human rights requirements.</p><p>Do not list unlawful or stolen goods, counterfeits, weapons or ammunition, controlled drugs, prescription medicines, tobacco or vaping products, alcohol, hazardous goods or exploitative services. Additional rules may apply to individual categories. Report unsafe or prohibited listings instead of negotiating.</p><a class="text-link" href="/safety">Safety and reporting guidance</a></section>
        <section class="panel form-stack"><h2>Food listings</h2><p>Lawful packaged food, produce and prepared food may be listed by sellers who are authorized to offer it. Do not list expired, recalled, unsafe or unlawfully prepared food. Sellers must comply with applicable food safety, licensing, storage and labelling requirements. CanadaMB does not certify sellers or inspect food. Report any unsafe listing.</p></section>
        <section class="panel form-stack"><h2>Real estate advertisements</h2><p>CanadaMB provides neutral, free property classifieds, where available. We do not act for buyers, sellers, landlords or tenants, negotiate transactions, accept deposits or transaction funds, or charge commissions or referral fees. Advertise only property you are authorized to offer. Eligible ordinary owner and landlord listings can be published after the required declarations and checks; professional for-sale advertising requires an approved agent profile with applicable registration and brokerage details. Approval is not a guarantee of authority, accuracy or a transaction. Verify the advertiser and property independently. Reports may result in removal while the matter is reviewed.</p><a class="text-link" href="/real-estate">Real estate listings</a></section>
        <section class="panel form-stack"><h2>Moderation and appeals</h2><p>Report a concern using the report control where available, or contact CanadaMB. A post may be restricted or removed, and serious or repeated violations can result in account restrictions. To ask the operator to reconsider a moderation decision, include the notice or page reference and what you think was missed. A review does not guarantee reinstatement. We may preserve necessary restricted evidence when reviewing a report, dispute or legal obligation, even after public removal.</p><a class="text-link" href="/contact?topic=appeal">Ask for a moderation review</a></section>
        <section class="panel form-stack"><h2>Copyright reports</h2><p>Identify the work, the exact CanadaMB page, your authority to report it and why you believe it infringes, and provide a way to reply. CanadaMB will assess the report and follow any applicable process. Do not send payment demands, passwords or unnecessary identity documents.</p><a class="text-link" href="/contact?topic=copyright">Report a copyright concern</a></section>
        <section class="panel form-stack"><h2>Privacy and support</h2><p>CanadaMB's operator handles support, moderation and privacy. We aim to send an initial response within five business days. Resolution can take longer, and any applicable legal timelines still apply.</p><div class="inline-actions"><a class="text-link" href="/privacy-overview">Account privacy and requests</a><a class="text-link" href="/contact">Contact CanadaMB</a></div></section>
        @php($businessSources = \App\Support\BusinessDirectory::attributions())
        @if($businessSources->isNotEmpty())
        <section class="panel form-stack" id="business-data-sources" tabindex="-1" data-section-link-target>
            <h2>Business directory data sources</h2>
            @foreach($businessSources as $source)
                <p><a href="{{ $source->url }}" rel="nofollow ugc">{{ $source->name }}</a> ·
                    @if(\App\Support\BusinessDirectory::centralAttribution($source))
                        <a href="https://cdla.dev/permissive-2-0/">CDLA-Permissive-2.0</a> ·
                        <a href="https://docs.overturemaps.org/attribution/#places">Overture Places attribution and providers</a>
                    @else
                        {{ $source->license }}
                    @endif
                </p>
            @endforeach
        </section>
        @endif
        <p class="field-note">CanadaMB is operated by Eugen Dik. Contact: <a class="text-link" href="mailto:support@canadamb.ca">support@canadamb.ca</a>.</p>
    </div>
</x-layouts.site>
