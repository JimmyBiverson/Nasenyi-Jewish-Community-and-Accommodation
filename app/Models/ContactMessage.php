<?php

namespace App\Models;

use Database\Factories\ContactMessageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['name', 'email', 'message', 'channel', 'phone', 'read_at', 'enquiry_reference'])]
class ContactMessage extends Model
{
    public const WEBSITE = 'website';

    public const ACCOMMODATION = 'accommodation';

    /** @use HasFactory<ContactMessageFactory> */
    use HasFactory;

    public static function newEnquiryReference(): string
    {
        return 'ENQ-'.strtoupper(bin2hex(random_bytes(12)));
    }

    protected function casts(): array
    {
        return ['read_at' => 'datetime'];
    }
}
