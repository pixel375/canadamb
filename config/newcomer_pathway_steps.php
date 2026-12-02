<?php

// Research navigation only: no eligibility decisions or fixed legal requirements.
return [
    'skilled-worker-overseas' => [
        ['title' => 'Check the provincial pathway', 'summary' => 'Read the current Skilled Worker Overseas eligibility and selection information. Identify the requirements that apply to your circumstances before preparing an application.', 'sources' => ['overseas', 'mpnp']],
        ['title' => 'Prepare program-specific evidence', 'summary' => 'Review the application process, the required supporting documents, and any language, credential or settlement funds requirements. Use the actual program checklist.', 'sources' => ['apply', 'language', 'funds']],
        ['title' => 'Understand the federal stage', 'summary' => 'Read the federal provincial nominee instructions and confirm the application steps that apply if nominated. Provincial selection is not a guarantee of permanent residence.', 'sources' => ['nominee', 'fees', 'processing']],
    ],
    'skilled-worker-in-manitoba' => [
        ['title' => 'Check your current circumstances', 'summary' => 'Use the Skilled Worker in Manitoba eligibility page to check employment, status and other program requirements. Confirm whether the pathway is accepting applications relevant to you.', 'sources' => ['worker', 'mpnp']],
        ['title' => 'Review provincial application instructions', 'summary' => 'Identify the supporting evidence requested for the particular pathway and keep copies of your documents securely.', 'sources' => ['apply', 'documents', 'funds']],
        ['title' => 'Review federal permanent residence instructions', 'summary' => 'If nominated, follow the applicable federal provincial nominee procedure. Check current fees and processing information.', 'sources' => ['nominee', 'fees', 'processing']],
    ],
    'international-education' => [
        ['title' => 'Explore provincial graduate pathways', 'summary' => 'Compare the International Education Stream options and requirements for your education and circumstances. Do not assume graduating automatically qualifies you.', 'sources' => ['education', 'mpnp']],
        ['title' => 'Check study and work authorization separately', 'summary' => 'Review federal study and work permit resources when planning your education or employment. Provincial immigration eligibility does not replace federal authorization.', 'sources' => ['study-permit', 'work-permit']],
        ['title' => 'Prepare the appropriate application', 'summary' => 'Use the applicable provincial application instructions and, if nominated, check the federal permanent residence process.', 'sources' => ['apply', 'nominee', 'fees']],
    ],
    'business-investor' => [
        ['title' => 'Review the provincial business options', 'summary' => 'Explore the Business Investor Stream and determine which current pathway is relevant before investing or signing agreements.', 'sources' => ['mpnp', 'business']],
        ['title' => 'Research the proposed business and costs', 'summary' => 'Read the official application process and identify any business planning, documentation or financial evidence requested. Obtain qualified independent advice where necessary.', 'sources' => ['business', 'representative', 'fraud']],
        ['title' => 'Confirm subsequent immigration steps', 'summary' => 'Check the instructions from Manitoba and IRCC for the applicable permit or permanent residence stage; a business investment alone does not guarantee immigration approval.', 'sources' => ['work-permit', 'nominee', 'processing']],
    ],
    'federal-immigration' => [
        ['title' => 'Compare programs', 'summary' => 'Use the official federal program explorer and consider provincial options if Manitoba is your intended destination.', 'sources' => ['programs', 'mpnp']],
        ['title' => 'Read the relevant application guide', 'summary' => 'Identify the actual program, instructions and supporting evidence before applying. Do not assume all federal programs share one process.', 'sources' => ['documents', 'fees', 'processing']],
        ['title' => 'Review regional and provincial options', 'summary' => 'Check current program availability directly with the responsible authority.', 'sources' => ['nominee', 'nominee-confirm', 'nominee-non-express', 'regional', 'rural-franco']],
    ],
    'work-and-study' => [
        ['title' => 'Choose the relevant authorization', 'summary' => 'Compare the official work and study resources and identify whether your plans require a permit or other authorization.', 'sources' => ['work-permit', 'study-permit']],
        ['title' => 'Research your documents and budget', 'summary' => 'Follow the instructions for the appropriate permit and application location, including any applicable fees and evidence.', 'sources' => ['work-outside', 'study-documents', 'fees']],
        ['title' => 'Prepare for travel only when authorized', 'summary' => 'Review official entry and arrival instructions, and keep temporary residence planning separate from permanent residence applications.', 'sources' => ['border', 'processing', 'programs']],
    ],
    'express-entry' => [
        ['title' => 'Identify the applicable program', 'summary' => 'Read the Express Entry overview and check which program requirements are relevant to you. Use official instructions rather than an unofficial points promise.', 'sources' => ['express-entry', 'programs']],
        ['title' => 'Prepare profile evidence', 'summary' => 'Review the profile instructions and any applicable language and educational credential requirements before submitting information.', 'sources' => ['express-profile', 'eca', 'language']],
        ['title' => 'Check invitations and application instructions', 'summary' => 'Follow IRCC instructions for your own application stage. Check current fees and processing information; a profile alone is not an approval.', 'sources' => ['express-apply', 'fees', 'processing']],
    ],
    'family-sponsorship' => [
        ['title' => 'Identify the family relationship', 'summary' => 'Compare official family sponsorship programs and check sponsor and applicant requirements for your relationship.', 'sources' => ['family-sponsor', 'sponsor-eligibility']],
        ['title' => 'Use the applicable application instructions', 'summary' => 'Review the documents, evidence and current process for that sponsorship category; keep private family documents out of community discussions.', 'sources' => ['spouse-sponsor', 'sponsor-apply', 'documents']],
        ['title' => 'Budget and follow official directions', 'summary' => 'Check current fees and processing information and use authorized representation if needed.', 'sources' => ['fees', 'processing', 'representative']],
    ],
    'work-permits' => [
        ['title' => 'Determine the authorization you need', 'summary' => 'Review permit types and the official work authorization guidance. Confirm whether an employer must provide supporting information for your situation.', 'sources' => ['work-type', 'work-permit']],
        ['title' => 'Check the application location and documents', 'summary' => 'Read the instructions relevant to applying from outside Canada if applicable, and check the supporting documents for your own circumstances.', 'sources' => ['work-outside', 'documents']],
        ['title' => 'Confirm fees, conditions and travel plans', 'summary' => 'Follow the current official instructions and avoid accepting promises of a guaranteed permit or paid job offer.', 'sources' => ['fees', 'processing', 'fraud', 'border']],
    ],
    'study-permits' => [
        ['title' => 'Research the study plan', 'summary' => 'Review current study permit instructions before committing to a school, tuition or travel. Confirm the requirements that apply to your proposed studies.', 'sources' => ['study-permit', 'study-documents']],
        ['title' => 'Identify documents and costs', 'summary' => 'Read the official supporting document instructions, fees and application guidance. Confirm requirements directly rather than relying on a generic list.', 'sources' => ['study-documents', 'fees', 'processing']],
        ['title' => 'Plan arrival and future options separately', 'summary' => 'Check travel instructions and any separate work authorization or immigration pathways you may wish to research.', 'sources' => ['border', 'work-permit', 'programs']],
    ],
    'rural-immigration' => [
        ['title' => 'Confirm the current program', 'summary' => 'Use IRCC’s rural and Francophone program pages to determine which process is currently available. Read the transition instructions rather than assuming a pilot or permanent program is open.', 'sources' => ['rural-pilot', 'rural-program', 'rural-franco']],
        ['title' => 'Research participating communities', 'summary' => 'Check the applicable program page and Manitoba regional resources for community participation, local processes and relevant employer information.', 'sources' => ['rural-franco', 'regional']],
        ['title' => 'Verify official instructions before applying', 'summary' => 'Follow the current application instructions for the identified program. Independently verify job offers and avoid guaranteed immigration promises.', 'sources' => ['rural-program', 'programs', 'fraud']],
    ],
    'refugee-protection' => [
        ['title' => 'Distinguish resettlement and asylum', 'summary' => 'Read the official refugee resettlement and asylum pages to understand the separate processes. Do not treat them as interchangeable immigration pathways.', 'sources' => ['refugee-resettle', 'asylum']],
        ['title' => 'Seek appropriate individual help', 'summary' => 'Use official contact resources and consider qualified authorized legal assistance. Individual facts and deadlines can be important.', 'sources' => ['contact', 'representative']],
        ['title' => 'Protect personal information', 'summary' => 'Follow the responsible authority’s instructions for documents and communications. Do not post sensitive protection claims, identification or case details in the community forum.', 'sources' => ['documents', 'fraud']],
    ],
];
