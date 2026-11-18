<?php

namespace App\Support;

use App\Models\CsrApprovals;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Email and approval-display helpers shared by CsrDocumentController (status emails) and the
 * csr:notify-overdue command, so both resolve recipients the same way:
 * section groups from config/csr.php, emails from the RapidX users table, each address once.
 * Moved here unchanged from CsrDocumentController, except getSectionGroupUserIds' $positions parameter
 * (default: Review Staff only, as before) and getConfiguredEmails (used by getAlwaysCcEmails and the overdue CC).
 */
trait CsrMailHelpers
{
    /**
     * Local users.id -> email from the RapidX users table (via users.rapidx_user_id).
     * Only users active in both systems with a valid email; everyone else is skipped with a warning.
     */
    private function getUserEmails(array $userIds, array $logContext){
        $userIds = array_values(array_unique(array_filter($userIds)));

        if (empty($userIds)) {
            return [];
        }

        $users = User::whereIn('id', $userIds)->get(['id', 'name', 'status', 'rapidx_user_id']);

        $rapidxUsers = DB::connection('rapidx')
            ->table('users')
            ->whereIn('id', $users->pluck('rapidx_user_id')->filter()->all())
            ->get(['id', 'email', 'user_stat'])
            ->keyBy('id');

        $emails = [];
        foreach ($userIds as $userId) {
            $user = $users->firstWhere('id', $userId);
            $rapidxUser = $user ? $rapidxUsers->get($user->rapidx_user_id) : null;

            $reason = null;
            if (!$user) {
                $reason = 'user not found';
            } else if ((int) $user->status !== 0) {
                $reason = 'inactive user';
            } else if (!$rapidxUser) {
                $reason = 'no RapidX account';
            } else if ((int) $rapidxUser->user_stat !== 1) {
                $reason = 'inactive in RapidX';
            } else if (!$this->isValidEmail($rapidxUser->email)) {
                $reason = 'empty or invalid email';
            }

            if ($reason !== null) {
                \Log::warning('CSR email: recipient skipped', $logContext + ['user_id' => $userId, 'name' => optional($user)->name, 'reason' => $reason]);
                continue;
            }

            $emails[] = trim($rapidxUser->email);
        }

        return $emails;
    }

    // users.section values (upper case, trimmed) of the section group(s) of a CSR's business processes (config/csr.php).
    // $businessProcess: an array ($csr->business_process_list) or a comma-separated string. Several values give
    // the union of their groups. $unmatched receives the values that are in no group.
    private function getSectionGroupSections($businessProcess, &$unmatched = null){
        $csrValues = array_values(array_unique(array_filter(array_map(function ($value) {
            return strtoupper(trim((string) $value));
        }, is_array($businessProcess) ? $businessProcess : explode(',', (string) $businessProcess)), 'strlen')));
        $userSections = [];
        $matched = [];

        foreach (config('csr.section_groups', []) as $group) {
            $groupCsrValues = array_map(function ($value) {
                return strtoupper(trim((string) $value));
            }, $group['csr_values'] ?? []);

            $groupMatches = array_intersect($csrValues, $groupCsrValues);

            if ($groupMatches) {
                $matched = array_merge($matched, $groupMatches);

                foreach ($group['user_values'] ?? [] as $userValue) {
                    $userSections[] = strtoupper(trim((string) $userValue));
                }
            }
        }

        $unmatched = array_values(array_diff($csrValues, $matched));

        return array_values(array_unique($userSections));
    }

    // Active users with one of $positions (users.position; default 2 = Review Staff) whose section is in the
    // section group(s) of the CSR's business processes (config/csr.php). Each user once.
    private function getSectionGroupUserIds($businessProcess, array $logContext, array $positions = [2]){
        $unmatched = [];
        $userSections = $this->getSectionGroupSections($businessProcess, $unmatched);

        if (empty($userSections)) {
            \Log::warning('CSR email: business process is in no section group (config/csr.php)', $logContext + ['business_process' => $businessProcess]);
            return [];
        }

        // Some of the CSR's values matched a group, others did not: the email still goes to the matched groups
        if (!empty($unmatched)) {
            \Log::warning('CSR email: business process is in no section group (config/csr.php); its users are not notified', $logContext + ['business_process' => $unmatched]);
        }

        $userIds = User::where('status', 0)
            ->whereIn('position', array_map('strval', $positions)) // users.position is a string column
            ->get(['id', 'section'])
            ->filter(function ($user) use ($userSections) {
                return in_array(strtoupper(trim((string) $user->section)), $userSections, true);
            })
            ->pluck('id')
            ->all();

        if (empty($userIds)) {
            \Log::warning('CSR email: no active users in the section group', $logContext + ['business_process' => $businessProcess, 'sections' => array_values(array_unique($userSections)), 'positions' => $positions]);
        }

        return $userIds;
    }

    // config('csr.mail_always_cc'), comma-separated
    private function getAlwaysCcEmails(array $logContext){
        return $this->getConfiguredEmails('csr.mail_always_cc', 'CSR_MAIL_ALWAYS_CC', $logContext);
    }

    // Comma-separated addresses from a config key; invalid ones are skipped with a warning naming the .env setting (never its value)
    private function getConfiguredEmails($configKey, $settingName, array $logContext){
        $emails = [];

        foreach (explode(',', (string) config($configKey)) as $email) {
            $email = trim($email);

            if ($email === '') {
                continue;
            }

            if (!$this->isValidEmail($email)) {
                \Log::warning("CSR email: invalid {$settingName} address skipped", $logContext);
                continue;
            }

            $emails[] = $email;
        }

        return $emails;
    }

    // Line breaks are rejected too, so an address can never add mail headers
    private function isValidEmail($email){
        $email = trim((string) $email);

        return $email !== '' && !preg_match('/[\r\n]/', $email) && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
    }

    // Case-insensitive de-duplication; addresses already in $exclude are dropped
    private function uniqueEmails(array $emails, array $exclude = []){
        $seen = [];
        foreach ($exclude as $email) {
            $seen[strtolower($email)] = true;
        }

        $unique = [];
        foreach ($emails as $email) {
            $key = strtolower($email);

            if (!isset($seen[$key])) {
                $seen[$key] = true;
                $unique[] = $email;
            }
        }

        return $unique;
    }

    // Subject comes from database values only; control characters (line breaks) are removed and the length capped
    private function cleanMailHeader($text, $maxLength = 200){
        $text = trim((string) preg_replace('/[\x00-\x1F\x7F]+/', ' ', (string) $text));

        return mb_substr($text, 0, $maxLength);
    }

    private function getApprovalStepLabel($approvalLevel){
        return CsrApprovals::POSITION_LABELS[(string) $approvalLevel] ?? 'N/A';
    }

    // Most recent disapproved approval row (any round), or null. CSRs disapproved before approver tracking have none.
    // csr_approvals.status '2' = Disapproved (CsrDocumentController::APPROVAL_DISAPPROVED)
    private function getLatestDisapproval($approvals){
        return $approvals
            ->filter(function ($approval) {
                return (string) $approval->status === '2';
            })
            ->sortByDesc('id')
            ->first();
    }

    // Who acted on an approval row; "(Admin)" when an admin acted instead of the assignee
    private function getApprovalActorName($approval){
        $actor = optional($approval)->acted_by_info;

        if (!$actor) {
            return 'N/A';
        }

        $isAdminOnBehalf = (int) $actor->position === 0 && (int) $approval->acted_by !== (int) $approval->assigned_user_id;

        return $actor->name . ($isAdminOnBehalf ? ' (' . config('csr.positions.0.label') . ')' : '');
    }

    private function formatMailDate($value, $withTime = true){
        if (empty($value)) {
            return 'N/A';
        }

        return date($withTime ? 'M j, Y g:i A' : 'M j, Y', strtotime((string) $value));
    }

    private function valueOrNA($value){
        return ($value === null || $value === '') ? 'N/A' : $value;
    }
}
