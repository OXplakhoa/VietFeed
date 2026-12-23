<?php

// Automatic StoryLens grouping: articles from different newspapers about the same event become one Story.
// Text comparison only, no AI calls.
return [
    'auto_group' => (bool) env('STORYLENS_AUTO_GROUP', false),

    // Average similarity (0..1) inside a group. Lower finds more groups but starts mixing separate events.
    'threshold' => (float) env('STORYLENS_GROUP_THRESHOLD', 0.3),

    'window_hours' => 48,
    'min_articles' => 3,
    'max_articles' => 12,
];
