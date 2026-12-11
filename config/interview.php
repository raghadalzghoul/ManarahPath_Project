<?php

return [
    // Fixed interview length. The user does not choose it.
    'min_seconds' => 180,   // 3 minutes
    'max_seconds' => 300,   // 5 minutes (hard server-side deadline)

    // Warn the candidate when this many seconds remain.
    'warning_seconds' => 30,

    // An answer shorter than this is flagged is_reliable = false.
    'min_reliable_answer_seconds' => 20,

    // Longest single answer.
    'max_answer_seconds' => 90,

    // Video is deleted this many days after the interview ends.
    'video_retention_days' => 7,

    // Maximum interviews running at once (server capacity guard).
    'max_concurrent' => 50,


    
    /*
    |----------------------------------------------------------------------
    | Interview flow (questions and follow-ups)
    |----------------------------------------------------------------------
    */

    // How many main questions the AI prepares before the interview starts.
    'main_questions' => 5,

    // Extra questions, asked ONLY if the main ones finish before min_seconds.
    'reserve_questions' => 2,

    // At most this many follow-up questions after each main question.
    'max_follow_ups_per_question' => 1,

    // Don't start a new question when fewer than this many seconds are left.
    'wrap_up_seconds' => 40,

    // About how long one question takes (asking + answering). A follow-up is skipped
    // when the time left isn't enough for the main questions still to come.
    'seconds_per_question' => 40,

    /*
    |----------------------------------------------------------------------
    | AI (the interviewer's brain)
    |----------------------------------------------------------------------
    */

    'ai' => [
        // The model that plans the questions and decides the next one.
        'model' => env('OPENAI_INTERVIEW_MODEL', 'gpt-6-luna'),

        // If the AI is slower than this, we use the next planned question instead.
        'decide_timeout_seconds' => 4,
        'plan_timeout_seconds' => 25,

        // The pre-decision runs while the candidate is silent: nobody waits, so it can take longer.
        'draft_timeout_seconds' => 10,

        // "default" or "fast" (faster + more consistent, 2x price; still < 1 cent per interview).
        'service_tier' => env('OPENAI_SERVICE_TIER', 'default'),
    ],

    /*
    |----------------------------------------------------------------------
    | Analysis and report (after each answer, in the background)
    |----------------------------------------------------------------------
    | Ranges are [bad, good from, good until, bad again]: inside "good" = 100,
    | outside it the score goes down to 30 at the "bad" limits.
    */

    'analysis' => [
        'model' => env('OPENAI_ANALYSIS_MODEL', 'gpt-6-luna'),
        'timeout_seconds' => 40,

        'pace_wpm' => [70, 100, 160, 210],        // words per minute while speaking
        'fillers_per_minute' => [0, 0, 4, 15],    // "uh", "um", "يعني"...
        'pitch_cv' => [0.04, 0.12, 0.35, 0.6],    // voice melody: too flat (monotone) or too shaky
        'volume_cv' => [0, 0, 0.65, 1.2],         // volume steadiness
        'eye_contact_pct' => [10, 65, 100, 100],
        'head_movement' => [0, 0, 2, 5],          // % of the face width per frame

        // Answer score = content + language + voice + face
        'weights' => ['content' => 0.45, 'language' => 0.2, 'voice' => 0.2, 'face' => 0.15],
    ],

    /*
    |----------------------------------------------------------------------
    | Voice (text to speech, ElevenLabs)
    |----------------------------------------------------------------------
    */

    'tts' => [
        'ar' => [
            'voice' => 'dtZya8QgrkOnEbmiQOmI',   // Samir (Jordanian, male)
            'planned_model' => 'eleven_v4',      // before the interview: best quality
            'live_model' => 'eleven_v4_turbo',   // during the interview: fast + good Arabic
        ],
        'en' => [
            'voice' => 'XrExE9yKIg1WjnnlVkGX',   // Matilda (professional, female)
            'planned_model' => 'eleven_v4',
            'live_model' => 'eleven_flash_v2_5', // fastest
        ],

        // 64 kbps is clear for speech and half the size of 128.
        'output_format' => 'mp3_44100_64',
        'timeout_seconds' => 20,
    ],

    /*
    |----------------------------------------------------------------------
    | Listening (speech to text, ElevenLabs Scribe, live in the browser)
    |----------------------------------------------------------------------
    */

    'stt' => [
        'model' => 'scribe_v3_live',
        'token_ttl_seconds' => 900, // ElevenLabs: a single-use token expires after 15 minutes
    ],

    // Said right after each answer, while the next question is decided (hides the waiting time).
    'filler' => [
        'ar' => 'حسناً، شكراً لك.',
        'en' => 'Okay, thank you.',
    ],

    // Said when the candidate asks what the question means (before the simpler version).
    'clarify' => [
        'ar' => 'بالتأكيد، دعني أوضّح.',
        'en' => 'Sure, let me explain.',
    ],

    // Said at the end of the interview.
    'closing' => [
        'ar' => 'شكراً لوقتك، انتهت المقابلة. جاري تجهيز تقريرك.',
        'en' => 'Thank you for your time, the interview is over. We are preparing your report.',
    ],

    // Used only if the AI fails to prepare a plan, so the interview can still run.
    'fallback_questions' => [
        'ar' => [
            'عرّفنا عن نفسك وعن خبرتك باختصار.',
            'احكيلنا عن مشروع اشتغلت عليه وأنت فخور فيه، وشو كان دورك فيه.',
            'احكيلنا عن مشكلة صعبة واجهتك بالشغل وكيف حليتها.',
            'كيف بتتعلم مهارة أو تقنية جديدة بسرعة؟',
            'ليش مهتم بهاي الوظيفة؟',
            'احكيلنا عن موقف اشتغلت فيه ضمن فريق وصار في خلاف، كيف تعاملت معه؟',
            'وين بتشوف حالك بعد ثلاث سنين؟',
        ],
        'en' => [
            'Tell us briefly about yourself and your experience.',
            'Tell us about a project you are proud of and what your role was.',
            'Describe a difficult problem you faced at work and how you solved it.',
            'How do you learn a new skill or technology quickly?',
            'Why are you interested in this role?',
            'Tell us about a time you disagreed with a teammate. How did you handle it?',
            'Where do you see yourself in three years?',
        ],
    ],
    
];
