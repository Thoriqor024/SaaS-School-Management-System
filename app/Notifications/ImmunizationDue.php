<?php

namespace App\Notifications;

use App\Models\Immunization;
use Illuminate\Notifications\Notification;

class ImmunizationDue extends Notification
{
    public function __construct(private Immunization $immunization, private string $alertKey)
    {
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        $due = $this->immunization->next_due_date;
        $overdue = $due !== null && $due->isPast();

        return [
            'title' => $overdue ? 'Imunisasi terlambat' : 'Imunisasi akan jatuh tempo',
            'body' => $this->immunization->displayName().' · '.$this->immunization->vaccine_name
                .' dosis '.$this->immunization->dose_number
                .($due ? ' · jadwal '.$due->toDateString() : ''),
            'url' => '/clinic/immunizations',
            'immunization_id' => $this->immunization->id,
            'alert_key' => $this->alertKey,
        ];
    }
}
