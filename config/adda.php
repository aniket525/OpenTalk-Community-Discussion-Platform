<?php

return [
    'media' => [
        'disk' => env('ADDA_MEDIA_DISK', 'local'),
        'directory' => 'media/posts',
        'image_max_kb' => (int) env('ADDA_IMAGE_MAX_KB', 5120),
        'image_max_files' => (int) env('ADDA_IMAGE_MAX_FILES', 4),
        'video_max_kb' => (int) env('ADDA_VIDEO_MAX_KB', 51200),
        'video_max_files' => (int) env('ADDA_VIDEO_MAX_FILES', 1),
    ],
];
