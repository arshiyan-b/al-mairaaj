@push('styles')
    <!-- DataTables CSS (Bootstrap 5 + Responsive) -->
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.8/css/dataTables.bootstrap5.min.css">
    <link rel="stylesheet" href="https://cdn.datatables.net/responsive/2.5.0/css/responsive.bootstrap5.min.css">

    <style>
        /* Controls sit at either end of their row, and wrap on small screens. */
        div.dataTables_wrapper > .row:not(.dt-row) {
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            margin: 0;
        }

        div.dataTables_wrapper > .row:not(.dt-row) > div {
            width: auto;
            flex: 0 1 auto;
            padding: 8px 0;
        }

        div.dataTables_wrapper > .dt-row { margin: 0; }
        div.dataTables_wrapper > .dt-row > div { padding: 0; }

        @media (max-width: 575.98px) {
            div.dataTables_wrapper > .row > div:has(> .dataTables_filter),
            div.dataTables_filter label,
            div.dataTables_wrapper div.dataTables_filter input {
                width: 100%;
            }
        }
    </style>
@endpush

@push('scripts')

    <!-- DataTables + Responsive extension -->
    <script src="https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.8/js/dataTables.bootstrap5.min.js"></script>
    <script src="https://cdn.datatables.net/responsive/2.5.0/js/dataTables.responsive.min.js"></script>
    <script src="https://cdn.datatables.net/responsive/2.5.0/js/responsive.bootstrap5.min.js"></script>

    <script>
        $(document).ready(function () {

            $('.datatable').each(function () {

                let table = $(this).DataTable({
                    responsive: true,
                    pageLength: 10,
                    lengthMenu: [5, 10, 25, 50],
                    order: [],
                    columnDefs: [
                        { orderable: false, targets: -1 },
                        // On narrow screens keep the name and the action buttons
                        // in view; other columns fold into the row's details.
                        { responsivePriority: 1, targets: 1 },
                        { responsivePriority: 2, targets: -1 }
                    ],
                    language: {
                        search: "",
                        searchPlaceholder: "Search...",
                        paginate: {
                            previous: "Prev",
                            next: "Next"
                        },
                        emptyTable: "No records found."
                    }
                });

                // <select data-filter-column="3"> filters that column. Matching is
                // exact, so "Active" doesn't also find "Inactive".
                $('select[data-filter-column]').on('change', function () {
                    const value = $.fn.dataTable.util.escapeRegex($(this).val());
                    table.column($(this).data('filter-column'))
                        .search(value ? '^\\s*' + value + '\\s*$' : '', true, false)
                        .draw();
                });

            });

        });
    </script>
@endpush