<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<style>
body{
    margin:0;
    padding:0;
    background:#ffffff;
    font-family: Arial, Helvetica, sans-serif;
}

.container{
    max-width:600px;
    margin:auto;
}

.header{
    text-align:center;
    padding:20px 15px;
}

.title{
    text-align:center;
    font-size:18px;
    font-weight:bold;
}

.text-center{
    text-align:center;
}

.details{
    margin:auto;
    font-size:12px;
}

.details td{
    padding:4px 8px;
}

.button{
    display:inline-block;
    background:#4A90E2;
    color:#ffffff !important;
    padding:10px 26px;
    border-radius:24px;
    font-size:13px;
}

.divider{
    border-top:1px solid #000;
    margin:20px 0;
}

.footer{
    font-size:11px;
    line-height:1.5;
    padding:15px;
}
</style>
</head>

<body>

<div class="container">

    <div class="header">
        <h2>Customer Specific Requirements System</h2>
    </div>

    {{-- Sent by CsrDocumentController::sendCsrStatusMail() and the csr:notify-overdue command. Only the texts below change by $event; the layout is shared. --}}
    @php
        $texts = [
            // Steps 3-4 (QAS Review, SCM Approval)
            'for_qas_review' => [
                'heading' => 'New CSR for QAS Review',
                'intro'   => 'DCC uploaded the CSR Matrix and CSR Manual of this CSR and submitted it for QAS review.',
                'action'  => 'QAS Staff: please download the CSR Matrix and CSR Manual, upload the updated CSR Matrix if needed, and submit the CSR for SCM approval.',
            ],
            'for_scm_approval' => [
                'heading' => 'CSR Waiting for SCM Approval',
                'intro'   => 'QAS Staff reviewed this CSR and submitted it for SCM approval. The first SCM approver to act decides.',
                'action'  => 'Please review the latest CSR Matrix and CSR Manual, then approve or disapprove this CSR.',
            ],
            'resubmitted_for_scm_approval' => [
                'heading' => 'CSR Resubmitted for SCM Approval',
                'intro'   => 'SCM disapproved this CSR earlier. QAS Staff updated it and resubmitted it for SCM approval. The latest disapproval is shown below.',
                'action'  => 'Please review the latest CSR Matrix and CSR Manual, then approve or disapprove this CSR.',
            ],
            'scm_disapproved' => [
                'heading' => 'CSR Disapproved by SCM',
                'intro'   => 'SCM disapproved this CSR and returned it to QAS review.',
                'action'  => 'QAS Staff: please update the CSR Matrix according to the remarks and resubmit the CSR for SCM approval.',
            ],
            'for_review' => [
                'heading' => 'New CSR for Review',
                'intro'   => 'A new CSR was submitted for review for your section.',
                'action'  => 'Please review this CSR and save the review evidence.',
            ],
            'for_approval' => [
                'heading' => 'CSR Waiting for Your Approval',
                'intro'   => 'You were selected as the Section Head approver for this CSR.',
                'action'  => 'Please approve or disapprove this CSR.',
            ],
            'resubmitted_for_approval' => [
                'heading' => 'CSR Resubmitted for Your Approval',
                'intro'   => 'This CSR was disapproved earlier. The Review Staff updated the review and resubmitted it for approval, and you were selected as the Section Head approver. The latest disapproval is shown below.',
                'action'  => 'Please approve or disapprove this CSR.',
            ],
            'qas_head_approval' => [
                'heading' => 'CSR Waiting for QAS Head Approval',
                'intro'   => 'The Section Head approved this CSR. One QAS Head approval is needed; the first QAS Head to act decides.',
                'action'  => 'Please approve or disapprove this CSR.',
            ],
            'done' => [
                'heading' => 'CSR Approved',
                'intro'   => 'Both approval steps are complete.',
                'action'  => 'No action needed. For your information.',
            ],
            'disapproved' => [
                'heading' => 'CSR Disapproved',
                'intro'   => 'This CSR was disapproved and returned to the Review Staff.',
                'action'  => 'Review Staff: please update the review (Review Staff part) and resubmit it for approval.',
            ],
            // Daily overdue reminders (php artisan csr:notify-overdue), one email per CSR until it leaves For Review or Disapproved
            'overdue' => [
                'heading' => 'OVERDUE: CSR Review Past Its Due Date',
                'intro'   => 'The review of this CSR is past its review due date.',
                'action'  => 'Review Staff: please complete the review and submit it for approval. This reminder is sent every day until then.',
            ],
            'overdue_disapproved' => [
                'heading' => 'OVERDUE: Disapproved CSR Waiting for the Review Staff',
                'intro'   => 'This CSR was returned after a disapproval and is waiting for the Review Staff. Its review due date has passed.',
                'action'  => 'Review Staff: please update the review and resubmit it for approval. This reminder is sent every day until then.',
            ],
        ];
        $text = $texts[$event] ?? ['heading' => 'CSR - Email Notification', 'intro' => '', 'action' => ''];

        $na = function ($value) {
            return ($value === null || $value === '') ? 'N/A' : $value;
        };

        $rows = [
            'CSR No.'          => $na($csr->control_no),
            'Document No.'     => $na($csr->document_no),
            'Title'            => $na($csr->document_title),
            'Revision'         => $na($csr->revision_no),
            'Customer'         => $na(optional($csr->customer_info)->customer_name),
            // Stored as "TS,CN"; shown as "TS, CN"
            'Business Process' => $na(implode(', ', $csr->business_process_list)),
            'Current Status'   => $statusLabel,
        ] + $details;
    @endphp

    <div class="title">
        {{ $text['heading'] }}
    </div>

    <br>

    <div class="text-center">
        <b>
            <p style="font-size:12px;">
                {{ $text['intro'] }} See details below:
            </p>
        </b>

        <br>

        <table class="details">
            @foreach ($rows as $label => $value)
                <tr>
                    <td><strong>{{ $label }}</strong></td>
                    {{-- e() escapes first; nl2br only keeps the line breaks of remarks --}}
                    <td>{!! nl2br(e($na($value))) !!}</td>
                </tr>
            @endforeach
        </table>

        <br>

        <p style="font-size:12px;">
            <strong>{{ $text['action'] }}</strong>
        </p>

        <br>

        <a href="{{ $link }}" class="button" style="display: inline-block; background: #4A90E2; color: #ffffff; font-family: Ubuntu, Helvetica, Arial, sans-serif, Helvetica, Arial, sans-serif; font-size: 13px; font-weight: normal; line-height: 100%; Margin: 0; text-decoration: none; text-transform: none; padding: 9px 26px 9px 26px; mso-padding-alt: 0px; border-radius: 24px;" target="_blank">
            Open CSR Details on RapidX
        </a>

    </div>

    <div class="divider"></div>

    <div class="footer">
        <p class="text-center">
            <strong><em>If there are any concerns with this CSR, call local 208.</em></strong>
        </p>

        <p style="text-align:justify;">
        Notice of Disclaimer:<br>
        This message contains confidential information intended for a specific individual and purpose,
        and is protected by law. If you are not the intended recipient, you should delete this message.
        Any disclosure, copying, or distribution of this message, or the taking of any action based on it,
        is strictly prohibited.
        </p>
    </div>

</div>

</body>
</html>
