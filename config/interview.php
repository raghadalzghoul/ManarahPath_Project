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
];
