@if (request()->routeIs('reports.case', 'reports.index', 'reports.show', 'dashboard', 'admin.reports.show'))
    <script type="application/json" data-case-messages>@json(__('cases.client'))</script>
@endif
