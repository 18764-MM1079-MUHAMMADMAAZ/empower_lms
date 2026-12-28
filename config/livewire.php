<?php

/*
| Only what differs from Livewire's own defaults. Uploads wait here until the form is saved; the real
| checks on type and size are in LessonFileInspector.
*/

return [

    'temporary_file_upload' => [
        'disk' => 'local',
        'rules' => ['required', 'file', 'max:'.(int) env('COURSES_MAX_VIDEO_MB', 500) * 1024],
        'directory' => 'livewire-tmp',
        'middleware' => ['auth', 'throttle:uploads'],
        'preview_mimes' => [],
        'max_upload_time' => 30,
        'cleanup' => true,
    ],

];
