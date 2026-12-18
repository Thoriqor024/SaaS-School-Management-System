<?php

namespace App\Notifications;

use App\Models\StaffReport;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

class ReportResponded extends Notification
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
        $status = $this->report->status === 'ditindaklanjuti' ? 'Ditindaklanjuti' : Str::title($this->report->status);

        return [
            'title' => "Tanggapan laporan: {$status}",
            'body' => $this->report->response
                ? Str::limit($this->report->response, 140)
                : 'Super admin memberi status '.Str::lower($status).' pada laporan Anda.',
            'url' => '/laporan',
            'report_id' => $this->report->id,
            'urgency' => $this->report->urgency,
        ];
    }
}
