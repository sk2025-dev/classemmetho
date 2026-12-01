<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class NewFamilyResponsable extends Mailable
{
    use Queueable, SerializesModels;

    public int $familyId;
    public string $familyNom;
    public int $oldResponsableId;

    public function __construct(int $familyId, string $familyNom, int $oldResponsableId)
    {
        $this->familyId = $familyId;
        $this->familyNom = $familyNom;
        $this->oldResponsableId = $oldResponsableId;
    }

    public function build()
    {
        return $this->subject('Nouvelle responsabilité familiale')
            ->view('emails.new-family-responsable');
    }
}