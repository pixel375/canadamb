<?php

// Personal planning prompts only, not a legal or application checklist.
return [
    'prepare' => [
        'title' => 'Before you move — planning checklist',
        'groups' => [
            ['title' => 'Research and application planning', 'items' => [
                ['Compare current immigration programs and official eligibility instructions.', 'programs'],
                ['Read the Manitoba program guidance if considering a provincial pathway.', 'mpnp'],
                ['Identify the application-specific document checklist and any translation instructions.', 'documents'],
                ['Check whether language testing or credential assessment applies to the selected program.', 'eca'],
                ['Review the current fees and plan a budget, including possible third-party costs.', 'fees'],
                ['Check whether settlement funds requirements apply to the selected program.', 'funds'],
                ['Check professional registration separately from any immigration credential assessment.', 'credential-recognition'],
                ['Check certification requirements if planning to work in a regulated trade.', 'trade-certification'],
                ['Plan one-time travel and setup costs separately from recurring rent, utilities, food, transport, clothing and emergency savings.', 'financial-preparation'],
                ['Estimate take-home income and expenses using actual local quotes; do not assume immediate employment.', 'budget-planning'],
            ]],
            ['title' => 'Documents and travel', 'items' => [
                ['Review police certificate instructions for relevant countries, if required.', 'police'],
                ['Check medical examination requirements applicable to your circumstances.', 'medical-temporary'],
                ['Follow official biometrics instructions if requested.', 'biometrics'],
                ['Check current processing times; avoid relying on a promised decision date.', 'processing'],
                ['Confirm travel authorization and documents before booking non-refundable travel.', 'border'],
                ['Research temporary accommodation, transportation, winter clothing and arrival support.', 'pre-arrival'],
                ['Check customs instructions for household goods if bringing or shipping belongings.', 'household-goods'],
                ['Check applicable animal import and travel instructions before bringing pets.', 'pets'],
                ['Review Manitoba cold weather preparation and safety guidance.', 'winter-health'],
            ]],
        ],
    ],
    'settle' => [
        'title' => 'After you arrive — settlement checklist',
        'groups' => [
            ['title' => 'Arrival and first days', 'items' => [
                ['Arrange safe accommodation, transportation and essential supplies.', 'post-arrival'],
                ['Find a settlement organization serving your area and check eligibility for its services.', 'settlement-finder'],
                ['Review Manitoba newcomer support options.', 'provincial-support'],
            ]],
            ['title' => 'Identification, health and housing', 'items' => [
                ['Check SIN eligibility and apply using the official service if eligible.', 'sin'],
                ['Check Manitoba health coverage eligibility and registration instructions.', 'health-registration'],
                ['Read tenancy guidance before paying a deposit or signing an agreement.', 'tenancies'],
                ['Check driver licensing and insurance requirements for your situation.', 'licence'],
            ]],
            ['title' => 'Work, education and finances', 'items' => [
                ['Check work authorization and explore employment support.', 'work'],
                ['Confirm employment rights, recruiter requirements and whether a requested fee is lawful before paying anyone.', 'worker-protection'],
                ['Find the regulator or apprenticeship authority for your occupation before assuming overseas credentials transfer.', 'credential-recognition'],
                ['Contact the local school division about enrolment and required documents, if applicable.', 'school'],
                ['Review tax residency, filing and newcomer benefit information.', 'tax'],
                ['Compare account-opening requirements, fees and banking options.', 'bank-account'],
                ['Research licensed childcare if needed; confirm availability with providers.', 'childcare'],
                ['Check winter travel guidance and plan for road and weather disruptions.', 'winter-travel'],
                ['Find out how to access primary care and other health services in Manitoba.', 'health-access'],
                ['Plan recurring expenses and emergency savings for your household.', 'post-arrival'],
            ]],
        ],
    ],
];
