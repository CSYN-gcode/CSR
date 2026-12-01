<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class YecEmailRecipients extends Model
{
    use HasFactory;

    protected $fillable = ['name', 'email', 'section'];

    /**
     * yec_email_recipients.section values (upper case, trimmed) of the YEC section group(s) of a CSR's
     * business processes (config/csr.php 'yec_section_groups'). Several values give the union of their groups.
     * $businessProcess: an array ($csr->business_process_list) or a comma-separated string ("TS,CN").
     * $unmatched receives the CSR values that are in no group.
     */
    public static function sectionsForBusinessProcesses($businessProcess, &$unmatched = null){
        $csrValues = array_values(array_unique(array_filter(array_map(function ($value) {
            return strtoupper(trim((string) $value));
        }, is_array($businessProcess) ? $businessProcess : explode(',', (string) $businessProcess)), 'strlen')));
        $sections = [];
        $matched = [];

        foreach (config('csr.yec_section_groups', []) as $group) {
            $groupCsrValues = array_map(function ($value) {
                return strtoupper(trim((string) $value));
            }, $group['csr_values'] ?? []);

            $groupMatches = array_intersect($csrValues, $groupCsrValues);

            if ($groupMatches) {
                $matched = array_merge($matched, $groupMatches);

                foreach ($group['recipient_values'] ?? [] as $recipientValue) {
                    $sections[] = strtoupper(trim((string) $recipientValue));
                }
            }
        }

        $unmatched = array_values(array_diff($csrValues, $matched));

        return array_values(array_unique(array_filter($sections, 'strlen')));
    }

    /**
     * The only "YEC recipients for these business processes" lookup: the CSR form's dropdown and the
     * server check on save both use it, so they can't disagree.
     * Active (status 0) recipients whose section (case and surrounding spaces ignored) is in the
     * YEC section group(s) of $businessProcess. Each recipient once, ordered by name.
     */
    public static function activeForBusinessProcesses($businessProcess){
        $unmatched = [];
        $sections = self::sectionsForBusinessProcesses($businessProcess, $unmatched);

        if (!empty($unmatched)) {
            \Log::warning('CSR YEC recipients: business process is in no YEC section group (config/csr.php yec_section_groups)', ['business_process' => $unmatched]);
        }

        if (empty($sections)) {
            return collect();
        }

        return self::where('status', 0)
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'section'])
            ->filter(function ($recipient) use ($sections) {
                return in_array(strtoupper(trim((string) $recipient->section)), $sections, true);
            })
            ->values();
    }
}
