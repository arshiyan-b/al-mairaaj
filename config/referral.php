<?php

return [

    /*
    | Students must enter a referral code to register: either another
    | student's personal code or one of the academy's own codes below, which
    | staff can hand to people who don't know a current student.
    |
    | Comma separated, e.g. ACADEMY_REFERRAL_CODES=ALMAIRAAJ,EXPO2027
    */
    'academy_codes' => array_values(array_filter(array_map(
        fn ($code) => strtoupper(trim($code)),
        explode(',', (string) env('ACADEMY_REFERRAL_CODES', 'ALMAIRAAJ'))
    ))),

];
