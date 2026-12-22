<?php

namespace App\Services\Bookings;

use Illuminate\Mail\Message;
use Symfony\Component\Mime\Part\DataPart;

final class RoyalDocumentLogo
{
    public const CID = 'royal-vacation-logo@royal-vacation';

    public static function path(): string
    {
        return resource_path('images/branding/royal-vacation-logo.jpeg');
    }

    public static function dataUri(): string
    {
        return 'data:image/jpeg;base64,' . base64_encode(file_get_contents(self::path()));
    }

    public static function embed(Message $message): void
    {
        $message->getSymfonyMessage()->addPart(
            DataPart::fromPath(self::path(), 'royal-vacation-logo.jpeg', 'image/jpeg')
                ->asInline()->setContentId(self::CID)
        );
    }
}
