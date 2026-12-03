@php $layout = 'layouts.super_user_layout'; @endphp

@extends($layout)

@section('title', 'Dashboard')
@section('content_page')
    <div class="content-wrapper">
        <!-- Main content -->
        <section class="content">
            <div class="container-fluid">
                <div class="row">
                    <h2 class="my-3">Dashboard</h2>
                </div>

                {{--
                    CSR counts (get_csr_dashboard_counts), every CSR, same as the CSR Documents list.
                    Each card opens the list filtered the same way (csr_documents?tab=pending&filter=...).
                    "Pending (not yet submitted)" is status Pending only; the Pending TAB of the list also holds every other status except Done.
                    Cards in workflow order; col-xl puts all five in one row on wide screens.
                --}}
                <div class="row">
                    <div class="col-xl col-lg-4 col-md-6 col-12">
                        <div class="small-box bg-info">
                            <div class="inner">
                                <h3 id="dashCountPendingOnly">-</h3>
                                <p>Pending (not yet submitted)</p>
                            </div>
                            <div class="icon"><i class="fas fa-hourglass-half"></i></div>
                            <a href="{{ route('csr_documents') }}?tab=pending&amp;filter=pending_only" class="small-box-footer">
                                View list <i class="fas fa-arrow-circle-right"></i>
                            </a>
                        </div>
                    </div>

                    <div class="col-xl col-lg-4 col-md-6 col-12">
                        <div class="small-box bg-indigo">
                            <div class="inner">
                                <h3 id="dashCountForQasReview">-</h3>
                                <p>For QAS Review</p>
                            </div>
                            <div class="icon"><i class="fas fa-clipboard-check"></i></div>
                            <a href="{{ route('csr_documents') }}?tab=pending&amp;filter=for_qas_review" class="small-box-footer">
                                View list <i class="fas fa-arrow-circle-right"></i>
                            </a>
                        </div>
                    </div>

                    <div class="col-xl col-lg-4 col-md-6 col-12">
                        <div class="small-box bg-purple">
                            <div class="inner">
                                <h3 id="dashCountForScmApproval">-</h3>
                                <p>For SCM Approval</p>
                            </div>
                            <div class="icon"><i class="fas fa-stamp"></i></div>
                            <a href="{{ route('csr_documents') }}?tab=pending&amp;filter=for_scm_approval" class="small-box-footer">
                                View list <i class="fas fa-arrow-circle-right"></i>
                            </a>
                        </div>
                    </div>

                    <div class="col-xl col-lg-4 col-md-6 col-12">
                        <div class="small-box bg-danger">
                            <div class="inner">
                                <h3 id="dashCountOverdue">-</h3>
                                <p>Overdue (For Review / Disapproved)</p>
                            </div>
                            <div class="icon"><i class="fas fa-calendar-times"></i></div>
                            <a href="{{ route('csr_documents') }}?tab=pending&amp;filter=overdue" class="small-box-footer">
                                View list <i class="fas fa-arrow-circle-right"></i>
                            </a>
                        </div>
                    </div>

                    <div class="col-xl col-lg-4 col-md-6 col-12">
                        <div class="small-box bg-warning">
                            <div class="inner">
                                <h3 id="dashCountForApproval">-</h3>
                                <p>For Approval</p>
                            </div>
                            <div class="icon"><i class="fas fa-user-check"></i></div>
                            <a href="{{ route('csr_documents') }}?tab=pending&amp;filter=for_approval" class="small-box-footer">
                                View list <i class="fas fa-arrow-circle-right"></i>
                            </a>
                        </div>
                    </div>
                </div>

                <div class="row">
                    <small class="text-muted" id="dashCountsNote">
                        Overdue = For Review or Disapproved, with a review due date before today (the same rule as the daily overdue emails).
                    </small>
                </div>

                {{-- Step 10: annual review monitoring (view_csr_monitoring, public/js/main/Dashboard.js) --}}
                <div class="row mt-4">
                    <div class="col-12">
                        <div class="card card-dark">
                            <div class="card-header">
                                <h3 class="card-title">CSR Review Monitoring</h3>
                            </div>

                            <div class="card-body">
                                <div class="row align-items-end mb-3">
                                    <div class="col-md-3 col-sm-6">
                                        <label for="monitoringStatus" class="mb-1"><strong>Status</strong></label>
                                        <select class="form-control" id="monitoringStatus">
                                            <option value="">All statuses</option>
                                        </select>
                                    </div>

                                    <div class="col-md-4 col-sm-6">
                                        <label for="monitoringCustomer" class="mb-1"><strong>Customer</strong></label>
                                        <select class="form-control" id="monitoringCustomer">
                                            <option value="">All customers</option>
                                        </select>
                                    </div>

                                    <div class="col-md-2 col-sm-6">
                                        <div class="form-check mt-2">
                                            <input type="checkbox" class="form-check-input" id="monitoringDueSoon">
                                            <label class="form-check-label" for="monitoringDueSoon">Due soon only</label>
                                        </div>
                                    </div>

                                    <div class="col-md-3 col-sm-6 text-md-right">
                                        <small class="text-muted">
                                            <span class="badge bg-danger">&nbsp;</span>
                                            Red: next annual review within <span id="monitoringWarningDays">{{ (int) config('csr.annual_review_warning_days', 30) }}</span> day(s), or overdue
                                        </small>
                                    </div>
                                </div>

                                <div class="table-responsive">
                                    <table id="tblCsrMonitoring" class="table table-bordered table-hover" style="width: 100%;">
                                        <thead>
                                            <tr>
                                                <th style="width: 5%;">Action</th>
                                                <th style="width: 22%;">CSR No. / Document</th>
                                                <th style="width: 13%;">Customer</th>
                                                <th style="width: 10%;">Date Received</th>
                                                <th style="width: 10%;">Status</th>
                                                <th style="width: 10%;">Last Review Date</th>
                                                <th style="width: 12%;">Next Annual Review</th>
                                                <th style="width: 13%;">Days Remaining</th>
                                            </tr>
                                        </thead>
                                    </table>
                                </div>

                                <small class="text-muted">
                                    Last Review Date = the QAS Head's final approval. Next Annual Review = Last Review Date + 1 year,
                                    or Date Received + 1 year when the CSR has not been reviewed yet. Cancelled CSRs and obsolete revisions are not listed.
                                </small>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    </div>
@endsection

<!--     {{-- JS CONTENT --}} -->
@section('js_content')
    <script type="text/javascript">
        $(document).ready(function(){
            const $counts = {
                pending_only: $('#dashCountPendingOnly'),
                for_qas_review: $('#dashCountForQasReview'),
                for_scm_approval: $('#dashCountForScmApproval'),
                overdue: $('#dashCountOverdue'),
                for_approval: $('#dashCountForApproval'),
            };

            $.ajax({
                url: "{{ route('get_csr_dashboard_counts') }}",
                method: "get",
                dataType: "json",
                success: function(response){
                    $.each($counts, function (key, $el) {
                        $el.text(Number(response[key] ?? 0));
                    });
                },
                error: function(xhr){
                    $.each($counts, function (key, $el) {
                        $el.text('?');
                    });
                    console.error('Dashboard counts failed:', xhr.responseText);
                },
            });
        });
    </script>
@endsection
