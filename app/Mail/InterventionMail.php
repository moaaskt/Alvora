<?php

namespace App\Mail;

use App\Models\AiIntervention;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Fase 12 — e-mail de retomada, só com opt-in do aluno. */
class InterventionMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public AiIntervention $intervention) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Continue de onde parou na Alvora');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.intervention', with: [
            'intervention' => $this->intervention,
            'courseTitle' => $this->intervention->enrollment?->course?->title,
            'lessonTitle' => $this->intervention->recommendedLesson?->title,
            'dashboardUrl' => route('student.dashboard'),
            'preferencesUrl' => route('settings.notifications'),
        ]);
    }
}
