<?php

return [
    'checked_on' => '2026-11-28',
    // Official directory references, not reviewed immigration instructions.
    'countries' => [
        'germany' => ['name' => 'Germany', 'code' => 'DE', 'aliases' => 'Deutschland', 'mission' => 'https://www.international.gc.ca/country-pays/germany-allemagne/index.aspx?lang=eng'],
        'india' => ['name' => 'India', 'code' => 'IN', 'aliases' => 'Bharat', 'mission' => 'https://www.international.gc.ca/country-pays/india-inde/index.aspx?lang=eng'],
        'philippines' => ['name' => 'Philippines', 'code' => 'PH', 'aliases' => 'Pilipinas', 'mission' => 'https://www.international.gc.ca/country-pays/philippines/index.aspx?lang=eng'],
        'russia' => ['name' => 'Russia', 'code' => 'RU', 'aliases' => 'Russian Federation', 'mission' => 'https://www.international.gc.ca/country-pays/russia-russie/index.aspx?lang=eng'],
        'ukraine' => ['name' => 'Ukraine', 'code' => 'UA', 'aliases' => '', 'mission' => 'https://www.international.gc.ca/country-pays/ukraine/index.aspx?lang=eng'],
        'united-states' => ['name' => 'United States', 'code' => 'US', 'aliases' => 'USA America United States of America', 'mission' => null],
    ],
    'sources' => [
        'programs' => ['title' => 'Explore Canadian immigration programs', 'authority' => 'IRCC', 'url' => 'https://ircc.canada.ca/explore-programs/'],
        'mpnp' => ['title' => 'Manitoba immigration programs', 'authority' => 'Manitoba Immigration', 'url' => 'https://immigratemanitoba.com/'],
        'apply' => ['title' => 'MPNP application process', 'authority' => 'Manitoba Immigration', 'url' => 'https://immigratemanitoba.com/mpnp/apply/'],
        'overseas' => ['title' => 'Skilled Worker Overseas eligibility', 'authority' => 'Manitoba Immigration', 'url' => 'https://immigratemanitoba.com/mpnp/skilled-worker/swo/eligibility/'],
        'worker' => ['title' => 'Skilled Worker in Manitoba eligibility', 'authority' => 'Manitoba Immigration', 'url' => 'https://immigratemanitoba.com/mpnp/skilled-worker/swm/eligibility/'],
        'education' => ['title' => 'International Education Stream', 'authority' => 'Manitoba Immigration', 'url' => 'https://immigratemanitoba.com/mpnp/ies/'],
        'business' => ['title' => 'Entrepreneur Pathway application', 'authority' => 'Manitoba Immigration', 'url' => 'https://immigratemanitoba.com/mpnp/bis/ep/apply/'],
        'nominee' => ['title' => 'Federal provincial nominee process', 'authority' => 'IRCC', 'url' => 'https://www.canada.ca/en/immigration-refugees-citizenship/services/immigrate-canada/provincial-nominees.html'],
        'contact' => ['title' => 'Contact IRCC about immigration', 'authority' => 'IRCC', 'url' => 'https://www.canada.ca/en/immigration-refugees-citizenship/corporate/contact-ircc.html'],
        'office' => ['title' => 'Find the responsible visa office', 'authority' => 'IRCC', 'url' => 'https://www.canada.ca/en/immigration-refugees-citizenship/corporate/contact-ircc/offices/international-visa-offices.html'],
        'vac' => ['title' => 'Find a visa application centre', 'authority' => 'IRCC', 'url' => 'https://www.canada.ca/en/immigration-refugees-citizenship/corporate/contact-ircc/offices/find-visa-application-centre.html'],
        'missions' => ['title' => 'Embassies and consulates by destination', 'authority' => 'Global Affairs Canada', 'url' => 'https://travel.gc.ca/assistance/embassies-consulates'],
        'police' => ['title' => 'Country-specific police certificate instructions', 'authority' => 'IRCC', 'url' => 'https://www.canada.ca/en/immigration-refugees-citizenship/services/application/medical-police/police-certificates/how.html'],
        'documents' => ['title' => 'Supporting documents and application guidance', 'authority' => 'IRCC', 'url' => 'https://www.canada.ca/en/immigration-refugees-citizenship/services/application/common-supporting-documents.html'],
        'biometrics' => ['title' => 'Biometrics instructions', 'authority' => 'IRCC', 'url' => 'https://www.canada.ca/en/immigration-refugees-citizenship/services/biometrics/how-to-give.html'],
        'processing' => ['title' => 'Current processing times', 'authority' => 'IRCC', 'url' => 'https://www.canada.ca/en/immigration-refugees-citizenship/services/application/check-processing-times.html'],
        'representative' => ['title' => 'Choose an authorized representative', 'authority' => 'IRCC', 'url' => 'https://www.canada.ca/en/immigration-refugees-citizenship/services/immigration-citizenship-representative/choose.html'],
        'fraud' => ['title' => 'Protect yourself from immigration fraud', 'authority' => 'IRCC', 'url' => 'https://www.canada.ca/en/immigration-refugees-citizenship/services/protect-fraud.html'],
        'pre-arrival' => ['title' => 'Before you arrive in Manitoba', 'authority' => 'Manitoba Immigration', 'url' => 'https://immigratemanitoba.com/life/pre-arrival/'],
        'post-arrival' => ['title' => 'After you arrive in Manitoba', 'authority' => 'Manitoba Immigration', 'url' => 'https://immigratemanitoba.com/settle/post-arrival/'],
    ],
    'pathways' => [
        'skilled-worker-overseas' => ['title' => 'Skilled Worker Overseas', 'summary' => 'Explore Manitoba’s overseas skilled worker pathway.', 'sources' => ['overseas', 'apply', 'nominee']],
        'skilled-worker-in-manitoba' => ['title' => 'Skilled Worker in Manitoba', 'summary' => 'Explore the pathway for workers already in Manitoba.', 'sources' => ['worker', 'apply', 'nominee']],
        'international-education' => ['title' => 'International Education Stream', 'summary' => 'Explore provincial options for Manitoba graduates.', 'sources' => ['education', 'apply', 'nominee']],
        'business-investor' => ['title' => 'Business Investor Stream', 'summary' => 'Explore business and entrepreneur resources.', 'sources' => ['mpnp', 'business', 'nominee']],
        'federal-immigration' => ['title' => 'Federal immigration programs', 'summary' => 'Explore Express Entry, family, regional and other federal programs.', 'sources' => ['programs', 'nominee']],
        'work-and-study' => ['title' => 'Work and study in Canada', 'summary' => 'Explore official temporary residence and permit resources.', 'sources' => ['programs', 'documents', 'processing']],
    ],
    'sections' => [
        'contacts' => ['title' => 'Official contacts', 'summary' => 'Use IRCC for immigration questions, its visa-office directory for processing jurisdiction and the consular directory for Canadian consular services abroad. Confirm services and appointments before visiting.', 'sources' => ['contact', 'office', 'vac', 'missions', 'representative', 'fraud']],
        'prepare' => ['title' => 'Prepare for your move', 'summary' => 'Read the guide and document checklist for your application category. Follow instructions from the responsible authority and check travel authorization before making travel plans.', 'sources' => ['documents', 'police', 'biometrics', 'processing', 'pre-arrival']],
        'settle' => ['title' => 'Settle in Manitoba', 'summary' => 'Explore arrival resources, housing, employment, education and community support. Eligibility for settlement services can depend on your status.', 'sources' => ['pre-arrival', 'post-arrival']],
    ],
];
