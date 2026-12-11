<?php

// Rules used so far; extend this file as modules add rules.
return [
    'confirmed' => 'Konfirmasi :attribute tidak cocok.',
    'current_password' => 'Kata sandi saat ini salah.',
    'email' => ':attribute harus berupa alamat email yang valid.',
    'lowercase' => ':attribute harus huruf kecil.',
    'max' => ['string' => ':attribute maksimal :max karakter.'],
    'min' => ['string' => ':attribute minimal :min karakter.'],
    'required' => ':attribute wajib diisi.',
    'string' => ':attribute harus berupa teks.',
    'unique' => ':attribute sudah digunakan.',

    'attributes' => [
        'current_password' => 'kata sandi saat ini',
        'email' => 'email',
        'name' => 'nama',
        'password' => 'kata sandi',
    ],
];
