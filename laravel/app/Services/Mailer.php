<?php

namespace App\Services;

use App\Models\EmailLog;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Email sending. Every email goes through Mailer::send() so it always appears in the Email Log.
 */
class Mailer
{
    /** True when real email sending is set up in .env (MAIL_MAILER=smtp ...). */
    public static function ready(): bool
    {
        return ! in_array(config('mail.default'), ['log', 'array', null], true);
    }

    /**
     * Send an HTML email and record it in email_logs.
     * Returns the status: 'sent', 'failed' or 'not_sent' (mail not configured yet).
     * $type / $refId link the log row to its record, e.g. ('voucher', 15).
     */
    public static function send(string $to, string $subject, string $html, string $type = '', ?int $refId = null): string
    {
        $status = 'not_sent';
        $error = '';

        if (self::ready()) {
            try {
                Mail::html($html, fn ($message) => $message->to($to)->subject($subject));
                $status = 'sent';
            } catch (Throwable $ex) {
                $status = 'failed';
                $error = mb_substr($ex->getMessage(), 0, 500);
            }
        }

        // Emails contain voucher codes, so the body is only kept when it was NOT really sent
        // (testing without SMTP). Sent emails keep just recipient, subject and status.
        EmailLog::create([
            'to_email' => $to, 'subject' => mb_substr($subject, 0, 250), 'body' => $status === 'sent' ? null : $html,
            'type' => $type, 'ref_id' => $refId, 'status' => $status, 'error' => $error,
        ]);

        return $status;
    }

    /** Wrap email content in the Giftkoo design. $content is HTML built by our own code. */
    public static function layout(string $content): string
    {
        return '<div style="background:#f7f7fa;padding:28px 12px;font-family:Arial,Helvetica,sans-serif;color:#242333;">'
            . '<div style="max-width:560px;margin:0 auto;background:#ffffff;border:1px solid #eeedf2;border-radius:12px;overflow:hidden;">'
            . '<div style="background:#7256df;padding:18px 26px;color:#ffffff;font-size:20px;font-weight:bold;">Giftkoo</div>'
            . '<div style="padding:26px;font-size:15px;line-height:1.6;">' . $content . '</div>'
            . '<div style="padding:14px 26px;border-top:1px solid #eeedf2;color:#89899a;font-size:12px;">This is an automated email from Giftkoo. Never share your voucher code or PIN with anyone.</div>'
            . '</div></div>';
    }

    /** Purple button for emails. $path is a page of the site, e.g. '/redeem'. */
    public static function button(string $label, string $path): string
    {
        $link = rtrim(config('app.url'), '/') . $path;
        return '<p style="margin:22px 0;"><a href="' . e($link) . '" style="background:#7256df;color:#ffffff;text-decoration:none;padding:12px 22px;border-radius:8px;font-weight:bold;display:inline-block;">' . e($label) . '</a></p>';
    }

    /** Box of label => value lines for emails (used for code / PIN). */
    public static function box(array $lines): string
    {
        $html = '<table style="width:100%;border-collapse:collapse;background:#f7f5ff;border:1px dashed #b9abf2;border-radius:10px;margin:18px 0;">';
        foreach ($lines as $label => $value) {
            $html .= '<tr><td style="padding:9px 16px;color:#6f6e80;font-size:13px;width:40%;">' . e($label) . '</td>'
                . '<td style="padding:9px 16px;font-size:16px;font-weight:bold;letter-spacing:.5px;">' . e($value) . '</td></tr>';
        }
        return $html . '</table>';
    }

    /**
     * Fill a template written by an admin/company. Placeholders look like {{employee_name}}.
     * The result is safe HTML: all text is escaped, new lines are kept.
     */
    public static function fillTemplate(string $text, array $values): string
    {
        $html = e($text);
        foreach ($values as $key => $value) {
            $html = str_replace('{{' . $key . '}}', e($value), $html);
        }
        return nl2br($html);
    }

    /** Same as fillTemplate but plain text (for the email subject). */
    public static function fillSubject(string $text, array $values): string
    {
        foreach ($values as $key => $value) {
            $text = str_replace('{{' . $key . '}}', (string) $value, $text);
        }
        return trim(preg_replace('/[\r\n]+/', ' ', $text));
    }
}
