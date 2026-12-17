<?php

namespace App\Mail;

use App\EmailTemplate;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class DynamicMail extends Mailable
{
    use Queueable, SerializesModels;

    public $mailData;
    public $template;

    public function __construct(EmailTemplate $template, $mailData = [])
    {
        $this->template = $template;
        $this->mailData = $mailData;
    }

    public function build()
    {
        $mail = $this->subject($this->parsePlaceholders($this->template->subject))
                     ->view($this->template->blade_view)
                     ->with($this->mailData);

        // ── Attachments — read from mailData['_attachments'] ──────────────────
        // Pass file paths inside mailData as '_attachments' => ['/abs/path/file.pdf']
        // Underscore prefix so it never conflicts with any blade variable.
        // No signature change — fully backward compatible.
        if (!empty($this->mailData['_attachments']) && is_array($this->mailData['_attachments'])) {
            foreach ($this->mailData['_attachments'] as $attachment) {
                /*
                 | Either a plain path, as before, or ['path' => ..., 'as' => ...]
                 | when the file's stored name is not what the reader should
                 | see. A COA is saved as coa-6b1142e0f-04-17.pdf; arriving in
                 | a dealer's inbox it should say which batch it is for.
                 */
                $path = is_array($attachment) ? ($attachment['path'] ?? null) : $attachment;
                $as   = is_array($attachment) ? ($attachment['as'] ?? null) : null;

                if (!empty($path) && file_exists($path)) {
                    $mail->attach($path, [
                        'as'   => $as ?: basename($path),
                        'mime' => mime_content_type($path),
                    ]);
                }
            }
        }

        // ── CC / BCC ───────────────────────────────────────────────────────────
        // CC = template cc_emails (DB) + dynamic mailData['_cc'] — merged & deduped.
        // Underscore prefix like '_attachments', so existing calls are untouched.
        $cc = array_values(array_filter((array) ($this->template->cc_emails ?? [])));

        if (!empty($this->mailData['_cc']) && is_array($this->mailData['_cc'])) {
            $cc = array_merge($cc, $this->mailData['_cc']);
        }

        $cc = array_values(array_unique(array_filter($cc, function ($e) {
            return filter_var($e, FILTER_VALIDATE_EMAIL);
        })));

        if (!empty($cc)) {
            $mail->cc($cc);
        }

        $bcc = array_values(array_filter((array) ($this->template->bcc_emails ?? [])));
        if (!empty($bcc)) {
            $mail->bcc($bcc);
        }

        return $mail;
    }

    /**
     * The subject as the recipient will see it, with its {placeholders} filled
     * in. Used for logging who was sent what without building the whole mail.
     */
    public function resolvedSubject()
    {
        return $this->parsePlaceholders($this->template->subject);
    }

    protected function parsePlaceholders($subject)
    {
        return preg_replace_callback('/\{([\w.]+)\}/', function ($matches) {
            $key = $matches[1];

            $special = $this->resolveSpecialPlaceholder($key);
            if ($special !== null) {
                return $special;
            }

            $value = $this->resolveDotNotation($key, $this->mailData);
            return $value !== null ? $value : $matches[0];
        }, $subject);
    }

    protected function resolveSpecialPlaceholder($key)
    {
        if ($key === 'dealer.business_name') {
            $dealer = isset($this->mailData['po'])
                ? $this->mailData['po']->dealer
                : (isset($this->mailData['dealer']) ? $this->mailData['dealer'] : null);

            if (!$dealer) return null;

            if (!empty($dealer->short_name))    return trim($dealer->short_name);
            if (!empty($dealer->business_name)) return explode(' ', trim($dealer->business_name))[0];
            if (!empty($dealer->name))          return explode(' ', trim($dealer->name))[0];

            return null;
        }

        if ($key === 'dealer.city') {
            $dealer = isset($this->mailData['po'])
                ? $this->mailData['po']->dealer
                : (isset($this->mailData['dealer']) ? $this->mailData['dealer'] : null);

            if (!$dealer || empty($dealer->city)) return null;

            return strtoupper(substr(trim($dealer->city), 0, 3));
        }

        if ($key === 'employee_name') {
            $employeeName = isset($this->mailData['employee'])
                ? $this->mailData['employee']['name']
                :'';

            return $employeeName;
        }

        return null;
    }

    protected function resolveDotNotation($key, $data)
    {
        $parts = explode('.', $key);
        $value = $data;

        foreach ($parts as $part) {
            if (is_array($value) && array_key_exists($part, $value)) {
                $value = $value[$part];
            } elseif (is_object($value) && isset($value->{$part})) {
                $value = $value->{$part};
            } else {
                return null;
            }
        }

        return is_scalar($value) ? $value : null;
    }
}