<?php

return [

    /*
    | Whether anyone who has a certificate's number can check it without signing in. The page shows
    | the name, course, practice and date that are printed on the certificate, and nothing else.
    | Platform admins can change it on the page Certificate designs; from then on this value is unused.
    */

    'public_verification' => (bool) env('CERTIFICATES_PUBLIC_VERIFICATION', true),

];
