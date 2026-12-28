<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;

class UpdateRequestMail extends Mailable
{
    use Queueable;

    public $recipientName;
    public $info;

    public function __construct($recipientName, array $info)
    {
        $this->recipientName = $recipientName;
        $this->info = $info;
    }

    public function build()
    {
        if ($this->info['event'] === 'new') {
            $subject = "Scan request update - " . ($this->info['requestLabel'] ?? $this->info['rqNum']);
        } else {
            $subject = 'Scan request ' . ($this->info['requestLabel'] ?? $this->info['rqNum']) . ' - ' . $this->info['status'];
        }
        return $this->subject($subject)->view('mail.request', [
            'recipientName' => $this->recipientName,
            'info' => $this->info,
            'heading' => $subject,
        ]);
    }
}
