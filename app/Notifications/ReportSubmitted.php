<?php

namespace App\Notifications;

use App\Models\StaffReport;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

class ReportSubmitted extends Notification
{
    public function __construct(private StaffReport $report)
    {
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        $urgency = Str::title($this->report->urgency);

        return [
            'title' => "Laporan baru dari {$this->report->reporter->name}",
            'body' => "Urgensi {$urgency} · Tujuan: {$this->report->addressee} — ".Str::limit($this->report->content, 120),
            'url' => '/laporan/kelola?open='.$this->report->id,
            'report_id' => $this->report->id,
            'urgency' => $this->report->urgency,
        ];
    }
}
