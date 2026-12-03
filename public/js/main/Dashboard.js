/**
 * Dashboard: CSR Review Monitoring table (Step 10, CsrMonitoringController).
 * Loaded on every page (js_links.blade.php); does nothing where #tblCsrMonitoring is missing.
 * Rows are red when the next annual review is due soon or overdue (review_flag from the server).
 */

const CSR_MONITORING_RED_FLAGS = ['overdue', 'due_soon'];

$(document).ready(function () {
    const $table = $('#tblCsrMonitoring');
    if (!$table.length) return;

    const $status = $('#monitoringStatus');
    const $customer = $('#monitoringCustomer');
    const $dueSoon = $('#monitoringDueSoon');

    // Sort by the plain *_sort value; show the formatted value
    const showLabel = (labelKey) => (data, type, row) => (type === 'display' ? row[labelKey] : data);

    const dtMonitoring = $table.DataTable({
        processing: true,
        serverSide: true,
        ajax: {
            url: 'view_csr_monitoring',
            data: function (d) {
                d.status = $status.val() || '';
                d.customer = $customer.val() || '';
                d.due_soon = $dueSoon.is(':checked') ? 1 : 0;
            },
        },
        order: [[6, 'asc']], // Next Annual Review, earliest first
        columns: [
            { data: 'action', orderable: false, searchable: false },
            // Escaped HTML from the server: CSR No., Document No. + Rev, Title (searched and sorted as one text, CSR No. first)
            { data: 'csr_label' },
            { data: 'customer_name' },
            { data: 'date_received_sort', render: showLabel('date_received'), searchable: false },
            { data: 'status_text', render: showLabel('status_label') },
            { data: 'last_review_sort', render: showLabel('last_review_date'), searchable: false },
            { data: 'next_review_sort', render: showLabel('next_review_date'), searchable: false },
            { data: 'days_remaining_sort', render: showLabel('days_remaining_label'), searchable: false },
        ],
        createdRow: function (row, data) {
            if (CSR_MONITORING_RED_FLAGS.includes(data.review_flag)) {
                $(row).addClass('table-danger');
            }
        },
    });

    $customer.select2({
        theme: 'bootstrap-5',
        width: '100%',
        placeholder: 'All customers',
        allowClear: true,
    });

    // Filter options ({ id, text }) and the red threshold from the server
    $.ajax({
        url: 'get_csr_monitoring_filters',
        method: 'GET',
        dataType: 'json',
        success: function (response) {
            (response.statuses ?? []).forEach((status) => {
                $status.append($('<option>', { value: status.id, text: status.text }));
            });

            $customer.select2('destroy').empty().append($('<option>', { value: '', text: 'All customers' }));
            $customer.select2({
                theme: 'bootstrap-5',
                width: '100%',
                placeholder: 'All customers',
                allowClear: true,
                data: response.customers ?? [],
            });
            $customer.val('').trigger('change.select2');

            if (response.warning_days !== undefined) {
                $('#monitoringWarningDays').text(response.warning_days);
            }
        },
        error: function (xhr) {
            console.error('Monitoring filters failed:', xhr.responseText);
        },
    });

    $status.on('change', () => dtMonitoring.ajax.reload());
    $customer.on('change', () => dtMonitoring.ajax.reload());
    $dueSoon.on('change', () => dtMonitoring.ajax.reload());
});
