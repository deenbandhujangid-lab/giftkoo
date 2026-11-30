<?php

namespace App\Http\Controllers;

use App\Exceptions\AppError;
use App\Models\EmailTemplate;
use App\Services\VoucherService;
use App\Support\Fmt;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Pages used by BOTH panels: send vouchers, voucher list, email templates.
 * The same methods answer /api/admin/... and /api/company/...
 * scope() tells them whose data to work on (set by the RequireRole middleware):
 *   null = super admin (all companies),  company id = that company only.
 */
class SharedController extends Controller
{
    private function scope(Request $request): ?int
    {
        return $request->attributes->get('scopeCompany');
    }

    // ---------------------------------------------------------------- send vouchers

    /** What the send form needs: templates, and for super admin the list of companies. */
    public function sendOptions(Request $request)
    {
        $scope = $this->scope($request);
        if ($scope === null) {
            return [
                'companies' => DB::select("SELECT id, name, wallet_balance FROM companies WHERE status = 'active' ORDER BY name"),
                'templates' => DB::select("SELECT id, name, company_id FROM email_templates WHERE status = 'active' ORDER BY name"),
            ];
        }
        return [
            'balance' => DB::scalar('SELECT wallet_balance FROM companies WHERE id = ?', [$scope]),
            'templates' => VoucherService::templatesForCompany($scope),
        ];
    }

    /** Read and check the send form. Used by preview AND by the real send, so both follow the same rules. */
    private function readSendForm(Request $request): array
    {
        $scope = $this->scope($request);
        // Super admin picks a company, or none = send directly from Giftkoo without any wallet.
        $companyId = $scope ?? (Fmt::int($request->input('company_id')) ?: null);
        $templateId = Fmt::int($request->input('template_id')) ?: null;
        $company = $companyId ? DB::selectOne("SELECT id, name, wallet_balance FROM companies WHERE id = ? AND status = 'active'", [$companyId]) : null;

        if ($companyId && ! $company) {
            throw new AppError('Please choose an active company.');
        }
        if ($templateId && ! in_array($templateId, array_column(VoucherService::templatesForCompany($companyId), 'id'))) {
            throw new AppError('This email template is not available for the selected company.');
        }
        $list = $request->input('recipients');
        if (! is_array($list) || ! $list) {
            throw new AppError('Please add at least one recipient.');
        }
        [$recipients, $problems] = VoucherService::checkRecipients($list, Fmt::str($request->input('default_amount'), 12));
        if (! $recipients) {
            throw new AppError('No valid recipients. ' . ($problems[0]['reason'] ?? ''));
        }

        return [
            'company' => $company, 'companyId' => $companyId, 'templateId' => $templateId,
            'recipients' => $recipients, 'problems' => $problems,
            'occasion' => Fmt::str($request->input('occasion'), 120), 'message' => Fmt::str($request->input('message'), 1000),
        ];
    }

    /** Step 1: nothing is saved. Returns the checked list, totals and how the email will look. */
    public function sendPreview(Request $request)
    {
        $form = $this->readSendForm($request);
        $total = array_sum(array_column($form['recipients'], 'amount'));
        $first = $form['recipients'][0];

        return [
            'recipients' => $form['recipients'],
            'problems' => $form['problems'],
            'total' => $total,
            'company' => $form['company'],
            'enough' => ! $form['company'] || $form['company']->wallet_balance >= $total,
            'email' => VoucherService::buildVoucherEmail([
                'template_id' => $form['templateId'], 'recipient_name' => $first['name'], 'company_name' => $form['company']?->name,
                'amount' => $first['amount'], 'occasion' => $form['occasion'], 'message' => $form['message'],
                'expires_at' => date('Y-m-d', strtotime('+' . config('giftkoo.voucher_valid_days') . ' days')),
                'code' => 'GK-XXXX-XXXX-XXXX', 'pin' => 'XXXXXX',
            ]),
        ];
    }

    /** Step 2: create the vouchers, debit the wallet, send the emails. */
    public function send(Request $request)
    {
        $requestId = Fmt::str($request->input('request_id'), 40);
        if (! preg_match('/^[a-zA-Z0-9-]{8,40}$/', $requestId)) {
            throw new AppError('Please preview again before sending.');
        }
        $form = $this->readSendForm($request);
        set_time_limit(0); // a big bulk send needs time to email everyone

        $result = VoucherService::issueVouchers($form['companyId'], $form['recipients'], $form['occasion'], $form['message'], $form['templateId'], $request->user()->id, $requestId);
        $result['message'] = "{$result['count']} voucher(s) created."
            . ($result['notSent'] ? " {$result['notSent']} email(s) could not be sent — see the Email column; you can resend them." : ' All emails sent.');
        return $result;
    }

    // ---------------------------------------------------------------- voucher list

    public function vouchers(Request $request)
    {
        $where = ['1 = 1'];
        $params = [config('giftkoo.max_pin_attempts')];

        $companyId = $this->scope($request) ?? Fmt::int($request->query('company'));
        if ($companyId) {
            $where[] = 'v.company_id = ?';
            $params[] = $companyId;
        }
        $search = Fmt::str($request->query('q'), 100);
        if ($search !== '') {
            $where[] = '(v.code LIKE ? OR v.recipient_email LIKE ? OR v.recipient_name LIKE ?)';
            array_push($params, "%$search%", "%$search%", "%$search%");
        }
        if (in_array($request->query('status'), ['active', 'redeemed', 'cancelled'], true)) {
            $where[] = 'v.status = ?';
            $params[] = $request->query('status');
        }

        // PIN is never sent to the panels — only the employee's email contains it.
        return ['vouchers' => DB::select(
            "SELECT v.id, v.code, v.company_id, v.recipient_name, v.recipient_email, v.amount, v.balance, v.occasion, v.status,
                    v.email_status, v.expires_at, v.created_at, c.name AS company_name,
                    v.failed_attempts >= ? AS locked, (v.status = 'active' AND v.expires_at < CURDATE()) AS expired
               FROM vouchers v LEFT JOIN companies c ON c.id = v.company_id
              WHERE " . implode(' AND ', $where) . ' ORDER BY v.id DESC LIMIT ' . ($request->query('all') ? 20000 : 300),
            $params
        )];
    }

    /** Voucher the current panel is allowed to act on. */
    public function findVoucher(Request $request, int $id): object
    {
        $scope = $this->scope($request);
        $voucher = $scope === null
            ? DB::selectOne('SELECT * FROM vouchers WHERE id = ?', [$id])
            : DB::selectOne('SELECT * FROM vouchers WHERE id = ? AND company_id = ?', [$id, $scope]);
        if (! $voucher) {
            throw new AppError('Voucher not found.', 404);
        }
        return $voucher;
    }

    /** Send the same voucher email again. Never creates a new voucher or a second debit. */
    public function resendVoucher(Request $request, int $id)
    {
        $voucher = $this->findVoucher($request, $id);
        if ($voucher->status !== 'active') {
            throw new AppError('Only active vouchers can be emailed again.');
        }
        $status = VoucherService::sendVoucherEmail($voucher->id);
        return ['emailStatus' => $status, 'message' => "Email to {$voucher->recipient_email}: " . str_replace('_', ' ', $status) . '. No new voucher was created.'];
    }

    // ---------------------------------------------------------------- email templates
    // Super admin: creates templates for all companies or one company, can edit every template.
    // Company:     can use Giftkoo templates (read only) and create / edit its own.

    public function templates(Request $request)
    {
        $scope = $this->scope($request);
        $templates = $scope === null
            ? DB::select('SELECT t.*, c.name AS company_name FROM email_templates t LEFT JOIN companies c ON c.id = t.company_id ORDER BY t.id DESC')
            : DB::select("SELECT t.* FROM email_templates t WHERE (t.company_id IS NULL AND t.status = 'active') OR t.company_id = ? ORDER BY t.id DESC", [$scope]);
        foreach ($templates as $t) {
            $t->can_edit = $scope === null || $t->owner === 'company';
        }
        return [
            'templates' => $templates,
            'placeholders' => VoucherService::PLACEHOLDERS,
            'defaultBody' => VoucherService::DEFAULT_TEMPLATE['body'],
            'companies' => $scope === null ? DB::select('SELECT id, name FROM companies ORDER BY name') : [],
        ];
    }

    /** Template the current panel may change, or an error. */
    private function editableTemplate(Request $request, int $id): EmailTemplate
    {
        $scope = $this->scope($request);
        $template = $scope === null
            ? EmailTemplate::find($id)
            : EmailTemplate::where('id', $id)->where('company_id', $scope)->where('owner', 'company')->first();
        if (! $template) {
            throw new AppError('You cannot edit this template.', 403);
        }
        return $template;
    }

    private function readTemplateForm(Request $request): array
    {
        $form = [
            'name' => Fmt::str($request->input('name'), 120),
            'subject' => Fmt::str($request->input('subject'), 200),
            'body' => Fmt::str($request->input('body'), 5000),
            'company_id' => $this->scope($request) ?? (Fmt::int($request->input('company_id')) ?: null),
        ];
        if ($form['name'] === '' || $form['subject'] === '' || $form['body'] === '') {
            throw new AppError('Name, subject and message are required.');
        }
        return $form;
    }

    public function createTemplate(Request $request)
    {
        EmailTemplate::create($this->readTemplateForm($request) + ['owner' => $this->scope($request) === null ? 'giftkoo' : 'company']);
        return ['message' => 'Template created.'];
    }

    public function updateTemplate(Request $request, int $id)
    {
        $this->editableTemplate($request, $id)->update($this->readTemplateForm($request));
        return ['message' => 'Template updated.'];
    }

    public function toggleTemplate(Request $request, int $id)
    {
        $template = $this->editableTemplate($request, $id);
        $template->update(['status' => $template->status === 'active' ? 'inactive' : 'active']);
        return ['message' => 'Template ' . ($template->status === 'active' ? 'enabled' : 'disabled') . '.'];
    }
}
