<?php

namespace App\Exceptions;

use Symfony\Component\HttpKernel\Exception\HttpException;

final class BookingContactConfigurationUnavailable extends HttpException
{
    public const ERROR_CODE = 'BOOKING_CONTACT_CONFIGURATION_UNAVAILABLE';

    public function __construct()
    {
        parent::__construct(503, 'Booking contact configuration unavailable.');
    }
}
