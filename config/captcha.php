<?php

return [
    'aktif' => (bool) env('CAPTCHA_AKTIF', true),
    'panjang' => 5,
    'berlaku_menit' => 20,
];
