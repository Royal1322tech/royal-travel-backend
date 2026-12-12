<?php

return [
    'enabled' => env('B2B_BANK_TRANSFER_ENABLED', false),
    'accounts' => [
        'alexandria-usd' => ['bank_name' => 'Bank of Alexandria', 'account_name' => 'royal vacation',
            'account_number' => '173006403002', 'currency' => 'USD', 'swift' => 'Alexecgxxxx', 'iban' => null],
        'alexandria-egp' => ['bank_name' => 'Bank of Alexandria', 'account_name' => 'royal vacation',
            'account_number' => '173006403001', 'currency' => 'EGP', 'swift' => 'Alexecgxxxx', 'iban' => null],
    ],
];
