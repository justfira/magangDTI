<?php

return [
    // CAPTCHA pada form login & pendaftaran. Dimatikan saat pengujian otomatis (phpunit.xml).
    'aktif' => (bool) env('CAPTCHA_AKTIF', true),
    'panjang' => 5,
    'berlaku_menit' => 20,
];
