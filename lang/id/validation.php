<?php

return [
    'required' => ':attribute wajib diisi.',
    'required_without' => ':attribute wajib diisi.',
    'email' => ':attribute harus berupa email yang valid.',
    'unique' => ':attribute sudah dipakai.',
    'exists' => ':attribute tidak ditemukan.',
    'integer' => ':attribute harus berupa angka bulat.',
    'numeric' => ':attribute harus berupa angka.',
    'uuid' => ':attribute tidak valid.',
    'date' => ':attribute bukan tanggal yang valid.',
    'array' => ':attribute tidak valid.',
    'in' => ':attribute tidak valid.',
    'boolean' => ':attribute tidak valid.',
    'string' => ':attribute harus berupa teks.',
    'distinct' => ':attribute tidak boleh ganda.',
    'after_or_equal' => ':attribute harus sama atau setelah :date.',
    'min' => ['numeric' => ':attribute minimal :min.', 'string' => ':attribute minimal :min karakter.', 'array' => ':attribute minimal :min item.'],
    'max' => ['numeric' => ':attribute maksimal :max.', 'string' => ':attribute maksimal :max karakter.', 'array' => ':attribute maksimal :max item.'],
    'attributes' => [
        'business_name' => 'nama usaha', 'name' => 'nama', 'password' => 'kata sandi',
        'current_password' => 'kata sandi sekarang', 'phone' => 'nomor telepon', 'username' => 'username',
        'sell_price' => 'harga jual', 'buy_price' => 'harga beli', 'sku' => 'SKU',
    ],
];
