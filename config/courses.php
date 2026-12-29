<?php

return [

    /*
    | The largest files a course editor can upload, in megabytes. The web server and PHP
    | (upload_max_filesize, post_max_size) must allow at least as much.
    */

    'max_video_mb' => (int) env('COURSES_MAX_VIDEO_MB', 500),
    'max_document_mb' => (int) env('COURSES_MAX_DOCUMENT_MB', 50),
    'max_package_mb' => (int) env('COURSES_MAX_PACKAGE_MB', 200),

    /*
    | SCORM packages bring their own JavaScript, so they are only shown from a second address that
    | leads to this same application, for example https://content.example.com. Its host must differ from
    | the one in APP_URL, best with a domain of its own. Empty: there are no SCORM lessons.
    */

    'content_url' => env('COURSES_CONTENT_URL'),

];
