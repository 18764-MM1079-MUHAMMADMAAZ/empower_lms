<?php

return [

    /*
    | The LMS that this one replaces. Only "php artisan lms:import-moodle" uses these, and it only
    | reads. The database is the connection "moodle" of config/database.php. The data folder is the
    | "dataroot" of Moodle's config.php; the import needs its folder "filedir".
    */

    'data_path' => env('MOODLE_DATA_PATH'),

];
