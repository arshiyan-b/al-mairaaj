<?php

return [

    /*
    | Students can enter a referral code when they register: either another
    | student's personal code or one of the academy's own codes below, which
    | staff can hand out to see where sign-ups come from.
    |
    | Comma separated, e.g. ACADEMY_REFERRAL_CODES=ALMAIRAAJ,EXPO2027
    */
    'academy_codes' => array_values(array_filter(array_map(
        fn ($code) => strtoupper(trim($code)),
        explode(',', (string) env('ACADEMY_REFERRAL_CODES', 'ALMAIRAAJ'))
    ))),

];
