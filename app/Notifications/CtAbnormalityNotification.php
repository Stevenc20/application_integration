<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class CtAbnormalityNotification extends Notification
{
    use Queueable;

    public function __construct(
        public string $line,
        public string $itemName,
        public float $ctActual,
        public int $actualOk,
        public string $planWindow,
        public string $actualWindow,
        public string $workDate
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'ct_abnormality',
            'title' => "Abnormality CT Actual (< 5.7s) — {$this->line}",
            'message' => "Item {$this->itemName} tercatat CT Actual {$this->ctActual}s (< 5.7s) | OK: {$this->actualOk} pcs | Plan: {$this->planWindow} | Actual: {$this->actualWindow}",
            'line' => $this->line,
            'item_name' => $this->itemName,
            'ct_actual' => $this->ctActual,
            'work_date' => $this->workDate,
            'url' => '/data-mining',
        ];
    }
}
