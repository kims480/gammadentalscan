<?php

namespace App\Jobs;

use App\Mail\NewRequestMail;
use App\Mail\UpdateRequestMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class SendUpdateRequestMail implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public $tries = 1;
    private $email;
    private $name;
    private $data;

    public function __construct($email, $name, array $data)
    {
        $this->email = $email;
        $this->name = $name;
        $this->data = $data;
    }

    public function handle()
    {
        try {
            $mailable = $this->data['event'] === 'new'
                ? new NewRequestMail($this->name, $this->data)
                : new UpdateRequestMail($this->name, $this->data);
            Mail::to($this->email, $this->name)->send($mailable);
        } catch (\Throwable $e) {
            Log::warning('SendUpdateRequestMail failed for ' . $this->email . ': ' . $e->getMessage());
        }
    }
}
