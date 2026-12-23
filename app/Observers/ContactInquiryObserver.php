<?php

namespace App\Observers;

use App\Models\ContactInquiry;
use App\Notifications\NewContactInquiryCreated;
use App\Support\AdminNotifications;

class ContactInquiryObserver
{
    public function created(ContactInquiry $inquiry): void
    {
        AdminNotifications::send(new NewContactInquiryCreated($inquiry));
    }
}
