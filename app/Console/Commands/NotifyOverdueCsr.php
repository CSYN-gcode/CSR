<?php

namespace App\Console\Commands;

use App\Models\CsrDocuments;
use App\Support\CsrMailHelpers;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Daily overdue emails, ONE email per overdue CSR (no digest), every day until the CSR leaves For Review or Disapproved.
 *
 *   Overdue  CsrDocuments::overdueCondition(): status For Review or Disapproved AND review_due_date
 *            earlier than today in the app timezone. The dashboard count uses the same rule.
 *   To       active Review Staff (position 2) AND Section Heads (position 3) whose section is in the section
 *            group(s) of the CSR's business processes (config/csr.php section_groups, same as the "for review" email)
 *   CC       the originator (created_by), plus CSR_OVERDUE_CC when set. CSR_MAIL_ALWAYS_CC is NOT added.
 *            Each address once; users without a valid email are skipped with a warning.
 *
 * Test mode (config csr.mail_test_mode) writes the emails to laravel.log instead of sending them.
 * --dry-run prints each CSR and its recipients; nothing is sent, logged as sent, or marked.
 *
 * Twice on the same day: a cache lock stops two runs at once, and a per-CSR marker for today
 * (cache key csr:notify-overdue:sent:{Y-m-d}:{id}, kept 2 days) skips CSRs already emailed today.
 * A failed CSR is not marked, so running again the same day retries only the failed ones.
 * Needs a persistent cache driver shared by every run (file, database or redis; not array).
 *
 * Scheduled daily at 08:00 (app timezone) in app/Console/Kernel.php.
 */
class NotifyOverdueCsr extends Command
{
    use CsrMailHelpers;

    protected $signature = 'csr:notify-overdue
                            {--dry-run : Print each overdue CSR and who would be emailed, without sending anything}';

    protected $description = 'Email the Review Staff and Section Heads of each overdue CSR (For Review or Disapproved, review due date before today)';

    const LOCK_KEY = 'csr:notify-overdue:lock';
    const LOCK_SECONDS = 3600;
    const SENT_KEY_PREFIX = 'csr:notify-overdue:sent:';

    public function handle()
    {
        $today = CsrDocuments::overdueToday();
        $dryRun = (bool) $this->option('dry-run');

        if ($dryRun) {
            return $this->notifyOverdue($today, true);
        }

        $lock = Cache::lock(self::LOCK_KEY, self::LOCK_SECONDS);

        if (!$lock->get()) {
            Log::warning('CSR overdue: another run is still in progress; this run sent nothing', ['date' => $today]);
            $this->warn('Another csr:notify-overdue run is still in progress. Nothing was sent.');
            return 0;
        }

        try {
            return $this->notifyOverdue($today, false);
        } finally {
            $lock->release();
        }
    }

    private function notifyOverdue($today, $dryRun)
    {
        $csrs = CsrDocuments::with(['customer_info', 'approvals_info.acted_by_info'])
            ->whereNull('csr_documents.deleted_at')
            ->overdue()
            ->orderBy('review_due_date')
            ->orderBy('id')
            ->get();

        $this->info($csrs->count() . " overdue CSR(s) on {$today}" . ($dryRun ? ' (dry run: nothing is sent)' : ''));

        $summary = ['sent' => 0, 'test' => 0, 'dry_run' => 0, 'already_sent' => 0, 'skipped' => 0, 'failed' => 0];

        // One CSR's failure never stops the others (notifyOne catches everything)
        foreach ($csrs as $csr) {
            $summary[$this->notifyOne($csr, $today, $dryRun)]++;
        }

        if (!$dryRun) {
            Log::info('CSR overdue: run finished', ['date' => $today, 'overdue' => $csrs->count()] + $summary);
        }

        $this->info('Done: ' . json_encode($summary));

        return $summary['failed'] > 0 ? 1 : 0;
    }

    /**
     * Emails one CSR. Returns sent | test | dry_run | already_sent | skipped | failed.
     * Every real or test-mode attempt writes one log line with To, CC and the result.
     */
    private function notifyOne(CsrDocuments $csr, $today, $dryRun)
    {
        $logContext = ['csr_id' => $csr->id, 'control_no' => $csr->control_no, 'event' => 'overdue', 'date' => $today];
        $to = [];
        $cc = [];

        try {
            $sentKey = self::SENT_KEY_PREFIX . $today . ':' . $csr->id;

            if (!$dryRun && Cache::has($sentKey)) {
                Log::info('CSR overdue email: already sent today, skipped', $logContext + ['result' => 'already_sent']);
                $this->line("CSR {$csr->control_no} (id {$csr->id}): already emailed today, skipped");
                return 'already_sent';
            }

            // To: Review Staff (2) and Section Heads (3) of the CSR's section group(s); CC: originator + CSR_OVERDUE_CC
            $to = $this->getUserEmails($this->getSectionGroupUserIds($csr->business_process_list, $logContext, [2, 3]), $logContext);
            $cc = array_merge(
                $this->getUserEmails([$csr->created_by], $logContext),
                $this->getConfiguredEmails('csr.overdue_cc', 'CSR_OVERDUE_CC', $logContext)
            );

            // Each address once; anyone in both lists stays in To only (same as the status emails)
            $to = $this->uniqueEmails($to);
            $cc = $this->uniqueEmails($cc, $to);

            if (empty($to) && !empty($cc)) {
                Log::warning('CSR overdue email: no To recipients, sending to the CC addresses instead', $logContext + ['cc' => $cc]);
                $to = $cc;
                $cc = [];
            }

            $isDisapproved = (int) $csr->status === CsrDocuments::STATUS_DISAPPROVED;
            $daysOverdue = $csr->days_overdue;

            $subject = $this->cleanMailHeader(
                'CSR ' . $this->valueOrNA($csr->control_no)
                . ' | ' . $this->valueOrNA($csr->document_no) . ' Rev ' . $this->valueOrNA($csr->revision_no)
                . " | OVERDUE {$daysOverdue} day(s): "
                . ($isDisapproved ? 'Returned after Disapproval, Waiting for the Review Staff' : 'For Review')
            );

            if ($dryRun) {
                $this->line("CSR {$csr->control_no} (id {$csr->id}) | status {$csr->status} | due {$csr->review_due_date} | {$daysOverdue} day(s) overdue");
                $this->line('    To: ' . (empty($to) ? '(none: would be skipped)' : implode(', ', $to)));
                $this->line('    CC: ' . (empty($cc) ? '(none)' : implode(', ', $cc)));
                return 'dry_run';
            }

            if (empty($to)) {
                Log::warning('CSR overdue email skipped: no valid recipients', $logContext + ['to' => $to, 'cc' => $cc, 'result' => 'skipped']);
                $this->warn("CSR {$csr->control_no} (id {$csr->id}): skipped, no valid recipients");
                return 'skipped';
            }

            // Extra rows of the email (label => value); CSR No., Document No., Title, Revision, Business Process and status come from the template
            $details = [
                'Review due date' => $this->formatMailDate($csr->review_due_date, false),
                'Days overdue' => (string) $daysOverdue,
            ];

            if ($isDisapproved) {
                // CSRs disapproved before approver tracking have no row: shown as "Not recorded"
                $disapproval = $this->getLatestDisapproval($csr->approvals_info);
                $details['Disapproved by'] = $disapproval ? $this->getApprovalActorName($disapproval) : 'Not recorded';
                $details['Disapproved at position'] = $disapproval ? $this->getApprovalStepLabel($disapproval->approval_level) : 'Not recorded';
                $details['Disapproved on'] = $disapproval ? $this->formatMailDate($disapproval->acted_at) : 'Not recorded';
                $details['Latest remarks'] = $disapproval ? ($disapproval->remarks ?: 'None') : 'Not recorded';
            }

            $viewData = [
                'csr' => $csr,
                'event' => $isDisapproved ? 'overdue_disapproved' : 'overdue',
                'statusLabel' => $isDisapproved ? 'Disapproved (returned to the Review Staff)' : 'For Review',
                'details' => $details,
                'link' => config('csr.mail_link'),
            ];

            // Test mode: the 'log' mailer writes the whole email to laravel.log instead of sending it
            $testMode = (bool) config('csr.mail_test_mode');
            $mailer = $testMode ? Mail::mailer('log') : Mail::mailer();

            $mailer->send('mail.csr_mail', $viewData, function ($message) use ($to, $cc, $subject) {
                $message->to($to)->subject($subject);

                if (!empty($cc)) {
                    $message->cc($cc);
                }
            });

            // Marked only after a successful send, so a failed CSR is retried by a second run the same day
            Cache::put($sentKey, now()->toDateTimeString(), now()->addDays(2));

            Log::info($testMode ? 'CSR overdue email logged (test mode, not sent)' : 'CSR overdue email sent', $logContext + [
                'status' => (int) $csr->status,
                'days_overdue' => $daysOverdue,
                'to' => $to,
                'cc' => $cc,
                'subject' => $subject,
                'result' => 'success',
            ]);

            $this->line("CSR {$csr->control_no} (id {$csr->id}): " . ($testMode ? 'logged (test mode)' : 'sent') . ' to ' . implode(', ', $to));

            return $testMode ? 'test' : 'sent';
        } catch (\Throwable $e) {
            Log::error('CSR overdue email failed', $logContext + [
                'to' => $to,
                'cc' => $cc,
                'result' => 'failure',
                'error' => $e->getMessage(),
            ]);

            $this->error("CSR {$csr->control_no} (id {$csr->id}): failed ({$e->getMessage()})");

            return 'failed';
        }
    }
}
