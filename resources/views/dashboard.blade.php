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
                    "Pending (not yet submitted)" is status 1 only; the Pending TAB of the list also holds every other status except Done.
                --}}
                <div class="row">
                    <div class="col-lg-4 col-md-6 col-12">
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

                    <div class="col-lg-4 col-md-6 col-12">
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

                    <div class="col-lg-4 col-md-6 col-12">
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
