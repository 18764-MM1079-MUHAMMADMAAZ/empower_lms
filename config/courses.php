<?php

return [

    /*
    | The largest files a course editor can upload, in megabytes. The web server and PHP
    | (upload_max_filesize, post_max_size) must allow at least as much.
    */

    'max_video_mb' => (int) env('COURSES_MAX_VIDEO_MB', 500),
    'max_document_mb' => (int) env('COURSES_MAX_DOCUMENT_MB', 50),

];
