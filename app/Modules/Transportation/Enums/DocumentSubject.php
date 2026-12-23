<?php

namespace App\Modules\Transportation\Enums;

enum DocumentSubject: string
{
    case Partner = 'partner';
    case Vehicle = 'vehicle';
    case Driver = 'driver';
    case BankAccount = 'bank_account';
}
