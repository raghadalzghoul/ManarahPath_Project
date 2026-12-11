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
];
