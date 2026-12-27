<?php

/*
|--------------------------------------------------------------------------
| Who ManaraPath is for
|--------------------------------------------------------------------------
| ManaraPath is ONLY for fresh IT graduates. Every feature (CV analysis and
| enhancement, Job-Fit, Skill Development, Mock Interview) follows these rules.
*/

return [
    'audience' => [
        'description' => 'fresh IT graduates with 0 to 2 years of experience (graduation projects, internships, bootcamps)',
        'max_experience_years' => 2,
    ],

    // The IT fields we accept. A job outside them is refused everywhere in the app.
    'it_fields' => [
        'Software development (web, backend, frontend, full-stack)',
        'Mobile development',
        'Data analysis and data engineering',
        'AI and machine learning',
        'Cybersecurity',
        'Networking and system administration',
        'Cloud and DevOps',
        'Quality assurance and testing',
        'UI/UX design',
        'IT support and help desk',
        'Databases',
        'Game development',
        'Embedded systems and IoT',
        'IT business analysis and junior project roles',
    ],

    // The same job text is checked by the AI only once (then read from the cache).
    'scope_cache_days' => 30,

    // Uploaded CVs (English only, PDF or DOCX).
    'resume' => [
        'max_kb' => 5120,          // 5 MB
        'min_text_chars' => 300,   // less text than this = probably an image (scanned) PDF
        'max_text_chars' => 20000, // what is kept and sent to the AI
    ],

    // Job-Fit: the job post the candidate pastes.
    'job_fit' => [
        'min_description_chars' => 80,
        'max_description_chars' => 8000,
    ],

    /*
     | Plans: Free and Pro (Stripe, sandbox while testing).
     | Limits are per calendar month (they reset on the 1st). null = no limit.
     | "active_plans" is not monthly: how many learning plans can be in progress at the same time.
     */
    'plans' => [
        'free' => [
            'interviews' => 2,
            'job_fit' => 3,
            'cv_review' => 2,
            'cv_improve' => 1,
            'cv_tailor' => 1,
            'active_plans' => 1,
        ],
        'pro' => [
            'interviews' => 20, // fair use: each interview costs real money (voice + AI)
            'job_fit' => null,
            'cv_review' => null,
            'cv_improve' => null,
            'cv_tailor' => null,
            'active_plans' => null,
        ],
    ],

    // The Stripe price of Pro (create it in the Stripe dashboard: 4 JOD / month) → STRIPE_PRO_PRICE=price_...
    'pro_price' => env('STRIPE_PRO_PRICE'),
    'pro_price_label' => '4 JOD / month',
];
