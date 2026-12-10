<style>
    :root {
        --precinto-red: #c1121f;
        --precinto-red-dark: #780000;
        --precinto-red-deep: #4a0404;
        --precinto-red-mid: #8b0f18;
        --precinto-red-soft: #fdecee;
        --precinto-ink: #1f2937;
        --precinto-muted: #64748b;
        --precinto-line: #e5e7eb;
        --precinto-card: #ffffff;
    }

    .precinto-page {
        --precinto-ink: #1f2937;
        --precinto-muted: #64748b;
        --precinto-line: #e5e7eb;
        --precinto-card: #ffffff;
        color: var(--precinto-ink);
    }

    .precinto-hero {
        background: linear-gradient(135deg, var(--precinto-red-deep) 0%, var(--precinto-red-mid) 55%, var(--precinto-red) 100%);
        border: 0;
        border-radius: 1rem;
        box-shadow: 0 1rem 2rem rgba(120, 0, 0, .18);
        color: #fff;
        overflow: hidden;
        padding: 1.5rem;
        position: relative;
    }

    .precinto-hero::after {
        background: rgba(255, 255, 255, .08);
        border-radius: 50%;
        content: '';
        height: 220px;
        position: absolute;
        right: -55px;
        top: -120px;
        width: 220px;
    }

    .precinto-hero > * { position: relative; z-index: 1; }
    .precinto-hero h1,
    .precinto-hero h2 { font-weight: 800; letter-spacing: -.02em; }
    .precinto-hero .btn-light { color: var(--precinto-red-dark); font-weight: 700; }
    .precinto-hero .btn-outline-light:hover { color: var(--precinto-red-dark); }

    .precinto-kpi {
        background: var(--precinto-card);
        border: 1px solid var(--precinto-line);
        border-left: 4px solid var(--kpi-color, var(--precinto-red));
        border-radius: .85rem;
        min-height: 126px;
        transition: transform .18s ease, box-shadow .18s ease;
    }

    .precinto-kpi:hover {
        box-shadow: 0 .5rem 1.25rem rgba(0, 0, 0, .12);
        transform: translateY(-2px);
    }

    .precinto-kpi .kpi-icon { color: var(--kpi-color, var(--precinto-red)); font-size: 1.35rem; }
    .precinto-kpi .kpi-label { color: var(--precinto-muted); font-size: .72rem; font-weight: 800; letter-spacing: .08em; text-transform: uppercase; }
    .precinto-kpi .kpi-note { color: var(--precinto-muted); font-size: .78rem; }
    .precinto-kpi .kpi-value { color: var(--precinto-ink); font-size: 1.8rem; font-weight: 800; line-height: 1; }

    .precinto-panel {
        background: var(--precinto-card);
        border: 1px solid var(--precinto-line);
        border-radius: .85rem;
    }

    .precinto-panel-title { color: var(--precinto-ink); font-weight: 800; }

    .precinto-status {
        align-items: center;
        border-radius: 999px;
        display: inline-flex;
        font-size: .72rem;
        font-weight: 700;
        gap: .35rem;
        padding: .25rem .55rem;
    }

    .precinto-status.available { background: #d9f7e7; color: #087443; }
    .precinto-status.pending { background: #fff0c7; color: #9a5b00; }
    .precinto-status.support { background: #ffe0e3; color: #a22935; }

    .precinto-page .card-header {
        background: var(--precinto-card);
        border-bottom: 1px solid var(--precinto-line);
    }

    .precinto-page .text-primary { color: var(--precinto-red) !important; }

    .precinto-page .btn-primary {
        --bs-btn-active-bg: var(--precinto-red-dark);
        --bs-btn-active-border-color: var(--precinto-red-dark);
        --bs-btn-bg: var(--precinto-red);
        --bs-btn-border-color: var(--precinto-red);
        --bs-btn-hover-bg: var(--precinto-red-dark);
        --bs-btn-hover-border-color: var(--precinto-red-dark);
    }

    .precinto-page .btn-outline-primary {
        --bs-btn-active-bg: var(--precinto-red);
        --bs-btn-active-border-color: var(--precinto-red);
        --bs-btn-border-color: var(--precinto-red);
        --bs-btn-color: var(--precinto-red);
        --bs-btn-hover-bg: var(--precinto-red);
        --bs-btn-hover-border-color: var(--precinto-red);
    }

    .precinto-page .btn-outline-danger { --bs-btn-color: var(--precinto-red-dark); --bs-btn-border-color: var(--precinto-red-dark); }
    .precinto-page .badge.bg-primary { background: var(--precinto-red) !important; }
    .precinto-page .form-control:focus,
    .precinto-page .form-select:focus {
        border-color: #e08a90;
        box-shadow: 0 0 0 .2rem rgba(193, 18, 31, .15);
    }

    .precinto-nav .btn {
        border-radius: 999px;
        font-weight: 600;
    }

    .precinto-nav .btn-outline-secondary {
        border-color: var(--precinto-line);
        color: var(--precinto-muted);
    }

    .precinto-nav .btn-outline-secondary:hover {
        background: var(--precinto-red-soft);
        border-color: var(--precinto-red);
        color: var(--precinto-red);
    }

    .precinto-nav .btn-primary {
        background: var(--precinto-red);
        border-color: var(--precinto-red);
    }

    .precinto-page .table thead th {
        background: #7f1d1d;
        border-color: #7f1d1d;
        color: #fff;
        font-size: .72rem;
        letter-spacing: .04em;
        text-transform: uppercase;
        white-space: nowrap;
    }

    .precinto-page .table.table-striped > tbody > tr:nth-of-type(odd) > * {
        background: rgba(193, 18, 31, .03);
    }

    .precinto-page .regional-row td {
        background: rgba(193, 18, 31, .08) !important;
        color: var(--precinto-ink);
        font-weight: 800;
    }

    .precinto-page .pagination .page-item.active .page-link {
        background: var(--precinto-red);
        border-color: var(--precinto-red);
    }

    .precinto-page .pagination .page-link { color: var(--precinto-red); }

    .precinto-modal .modal-content { border: 0; border-radius: 1rem; overflow: hidden; }
    .precinto-modal .modal-header {
        background: linear-gradient(135deg, var(--precinto-red-deep), var(--precinto-red-mid));
        color: #fff;
    }
    .precinto-modal .modal-header .btn-close { filter: invert(1); }
    .precinto-modal .modal-footer { border-top: 1px solid var(--precinto-line); }
    .precinto-modal .modal-footer .btn-primary {
        background: var(--precinto-red);
        border-color: var(--precinto-red);
    }
    .precinto-modal .modal-footer .btn-primary:hover {
        background: var(--precinto-red-dark);
        border-color: var(--precinto-red-dark);
    }

    .precinto-page .alert-info {
        background: var(--precinto-red-soft);
        border-color: #f3c6ca;
        color: #7a1720;
    }

    /* ---------- Modo oscuro ---------- */
    html.dark-mode .precinto-page,
    body.dark-mode .precinto-page,
    [data-theme="dark"] .precinto-page {
        --precinto-card: #1f2937;
        --precinto-ink: #f1f5f9;
        --precinto-line: #3a4758;
        --precinto-muted: #aab7c7;
        --precinto-red-soft: #3a1418;
        color: var(--precinto-ink);
    }

    html.dark-mode .precinto-page .card,
    body.dark-mode .precinto-page .card,
    [data-theme="dark"] .precinto-page .card {
        background: var(--precinto-card);
        border-color: var(--precinto-line);
        color: var(--precinto-ink);
    }

    html.dark-mode .precinto-page .card-header,
    body.dark-mode .precinto-page .card-header,
    [data-theme="dark"] .precinto-page .card-header {
        background: #18212c;
        border-color: var(--precinto-line);
        color: var(--precinto-ink);
    }

    html.dark-mode .precinto-page .card-footer,
    body.dark-mode .precinto-page .card-footer,
    [data-theme="dark"] .precinto-page .card-footer {
        background: #18212c;
        border-color: var(--precinto-line);
        color: var(--precinto-muted);
    }

    html.dark-mode .precinto-page .form-control,
    html.dark-mode .precinto-page .form-select,
    body.dark-mode .precinto-page .form-control,
    body.dark-mode .precinto-page .form-select,
    [data-theme="dark"] .precinto-page .form-control,
    [data-theme="dark"] .precinto-page .form-select {
        background-color: #17202b;
        border-color: #455467;
        color: #f1f5f9;
    }

    html.dark-mode .precinto-page .form-control::placeholder,
    body.dark-mode .precinto-page .form-control::placeholder,
    [data-theme="dark"] .precinto-page .form-control::placeholder {
        color: #7d8da0;
    }

    html.dark-mode .precinto-page .form-select option,
    body.dark-mode .precinto-page .form-select option,
    [data-theme="dark"] .precinto-page .form-select option {
        background: #17202b;
        color: #f1f5f9;
    }

    /* Botones: evita que el hover se vea claro sobre fondo oscuro */
    html.dark-mode .precinto-page .btn-outline-secondary,
    body.dark-mode .precinto-page .btn-outline-secondary,
    [data-theme="dark"] .precinto-page .btn-outline-secondary {
        --bs-btn-color: #cbd5e1;
        --bs-btn-border-color: #455467;
        --bs-btn-hover-color: #ffffff;
        --bs-btn-hover-bg: #334155;
        --bs-btn-hover-border-color: #64748b;
        --bs-btn-active-color: #ffffff;
        --bs-btn-active-bg: #475569;
        --bs-btn-active-border-color: #64748b;
        --bs-btn-disabled-color: #64748b;
        --bs-btn-disabled-border-color: #334155;
    }

    html.dark-mode .precinto-page .btn-outline-primary,
    body.dark-mode .precinto-page .btn-outline-primary,
    [data-theme="dark"] .precinto-page .btn-outline-primary {
        --bs-btn-color: #fca5a5;
        --bs-btn-border-color: #b91c1c;
        --bs-btn-hover-color: #ffffff;
        --bs-btn-hover-bg: #b91c1c;
        --bs-btn-hover-border-color: #dc2626;
        --bs-btn-active-color: #ffffff;
        --bs-btn-active-bg: #dc2626;
        --bs-btn-active-border-color: #ef4444;
    }

    html.dark-mode .precinto-page .btn-secondary,
    body.dark-mode .precinto-page .btn-secondary,
    [data-theme="dark"] .precinto-page .btn-secondary {
        --bs-btn-color: #f8fafc;
        --bs-btn-bg: #334155;
        --bs-btn-border-color: #475569;
        --bs-btn-hover-color: #ffffff;
        --bs-btn-hover-bg: #475569;
        --bs-btn-hover-border-color: #64748b;
        --bs-btn-active-bg: #526075;
    }

    html.dark-mode .precinto-page .btn-outline-danger,
    body.dark-mode .precinto-page .btn-outline-danger,
    [data-theme="dark"] .precinto-page .btn-outline-danger {
        --bs-btn-color: #fca5a5;
        --bs-btn-border-color: #b91c1c;
        --bs-btn-hover-color: #ffffff;
        --bs-btn-hover-bg: #b91c1c;
        --bs-btn-hover-border-color: #dc2626;
        --bs-btn-active-bg: #dc2626;
        --bs-btn-active-border-color: #ef4444;
    }

    /* Navegacion interna en oscuro: hover rojo tenue, nunca claro */
    html.dark-mode .precinto-nav .btn-outline-secondary,
    body.dark-mode .precinto-nav .btn-outline-secondary,
    [data-theme="dark"] .precinto-nav .btn-outline-secondary {
        border-color: #455467;
        color: #cbd5e1;
    }

    html.dark-mode .precinto-nav .btn-outline-secondary:hover,
    body.dark-mode .precinto-nav .btn-outline-secondary:hover,
    [data-theme="dark"] .precinto-nav .btn-outline-secondary:hover {
        background: rgba(193, 18, 31, .28);
        border-color: var(--precinto-red);
        color: #fecaca;
    }

    /* Tablas */
    html.dark-mode .precinto-page .table,
    body.dark-mode .precinto-page .table,
    [data-theme="dark"] .precinto-page .table {
        --bs-table-color: #e2e8f0;
        --bs-table-bg: transparent;
        --bs-table-border-color: #3a4758;
        --bs-table-striped-color: #e2e8f0;
        --bs-table-striped-bg: rgba(255, 255, 255, .03);
        --bs-table-hover-color: #ffffff;
        --bs-table-hover-bg: rgba(193, 18, 31, .12);
        color: #e2e8f0;
    }

    html.dark-mode .precinto-page .table thead th,
    body.dark-mode .precinto-page .table thead th,
    [data-theme="dark"] .precinto-page .table thead th {
        background: #7f1d1d;
        border-color: #7f1d1d;
        color: #ffffff;
    }

    html.dark-mode .precinto-page .table.table-striped > tbody > tr:nth-of-type(odd) > *,
    body.dark-mode .precinto-page .table.table-striped > tbody > tr:nth-of-type(odd) > *,
    [data-theme="dark"] .precinto-page .table.table-striped > tbody > tr:nth-of-type(odd) > * {
        background: rgba(255, 255, 255, .03);
    }

    html.dark-mode .precinto-page .regional-row td,
    body.dark-mode .precinto-page .regional-row td,
    [data-theme="dark"] .precinto-page .regional-row td {
        background: rgba(193, 18, 31, .18) !important;
    }

    /* Alertas y paginacion */
    html.dark-mode .precinto-page .alert-info,
    body.dark-mode .precinto-page .alert-info,
    [data-theme="dark"] .precinto-page .alert-info {
        background: #3a1418;
        border-color: #7f1d1d;
        color: #fecaca;
    }

    html.dark-mode .precinto-page .pagination .page-link,
    body.dark-mode .precinto-page .pagination .page-link,
    [data-theme="dark"] .precinto-page .pagination .page-link {
        background: #17202b;
        border-color: #3a4758;
        color: #fca5a5;
    }

    html.dark-mode .precinto-page .pagination .page-item.active .page-link,
    body.dark-mode .precinto-page .pagination .page-item.active .page-link,
    [data-theme="dark"] .precinto-page .pagination .page-item.active .page-link {
        background: var(--precinto-red);
        border-color: var(--precinto-red);
        color: #ffffff;
    }

    html.dark-mode .precinto-page .pagination .page-item.disabled .page-link,
    body.dark-mode .precinto-page .pagination .page-item.disabled .page-link,
    [data-theme="dark"] .precinto-page .pagination .page-item.disabled .page-link {
        background: #1b2530;
        border-color: #3a4758;
        color: #64748b;
    }

    /* Modales (viven fuera de .precinto-page) */
    html.dark-mode .precinto-modal .modal-content,
    body.dark-mode .precinto-modal .modal-content,
    [data-theme="dark"] .precinto-modal .modal-content {
        background: #1f2937;
        border: 1px solid #3a4758;
        color: #f1f5f9;
    }

    html.dark-mode .precinto-modal .modal-footer,
    body.dark-mode .precinto-modal .modal-footer,
    [data-theme="dark"] .precinto-modal .modal-footer {
        border-color: #3a4758;
    }

    html.dark-mode .precinto-modal .form-control,
    html.dark-mode .precinto-modal .form-select,
    body.dark-mode .precinto-modal .form-control,
    body.dark-mode .precinto-modal .form-select,
    [data-theme="dark"] .precinto-modal .form-control,
    [data-theme="dark"] .precinto-modal .form-select {
        background-color: #17202b;
        border-color: #455467;
        color: #f1f5f9;
    }

    html.dark-mode .precinto-modal .form-select option,
    body.dark-mode .precinto-modal .form-select option,
    [data-theme="dark"] .precinto-modal .form-select option {
        background: #17202b;
        color: #f1f5f9;
    }

    html.dark-mode .precinto-modal .list-group-item,
    body.dark-mode .precinto-modal .list-group-item,
    [data-theme="dark"] .precinto-modal .list-group-item {
        background: #1f2937;
        border-color: #3a4758;
        color: #f1f5f9;
    }

    html.dark-mode .precinto-modal .alert-info,
    body.dark-mode .precinto-modal .alert-info,
    [data-theme="dark"] .precinto-modal .alert-info {
        background: #3a1418;
        border-color: #7f1d1d;
        color: #fecaca;
    }

    html.dark-mode .precinto-modal .text-muted,
    body.dark-mode .precinto-modal .text-muted,
    [data-theme="dark"] .precinto-modal .text-muted {
        color: #aab7c7 !important;
    }

    /* Botones dentro de modales: mismo comportamiento oscuro que las vistas */
    html.dark-mode .precinto-modal .btn-outline-secondary,
    body.dark-mode .precinto-modal .btn-outline-secondary,
    [data-theme="dark"] .precinto-modal .btn-outline-secondary {
        --bs-btn-color: #cbd5e1;
        --bs-btn-border-color: #455467;
        --bs-btn-hover-color: #ffffff;
        --bs-btn-hover-bg: #334155;
        --bs-btn-hover-border-color: #64748b;
        --bs-btn-active-color: #ffffff;
        --bs-btn-active-bg: #475569;
        --bs-btn-active-border-color: #64748b;
    }

    html.dark-mode .precinto-modal .btn-outline-primary,
    body.dark-mode .precinto-modal .btn-outline-primary,
    [data-theme="dark"] .precinto-modal .btn-outline-primary {
        --bs-btn-color: #fca5a5;
        --bs-btn-border-color: #b91c1c;
        --bs-btn-hover-color: #ffffff;
        --bs-btn-hover-bg: #b91c1c;
        --bs-btn-hover-border-color: #dc2626;
    }

    html.dark-mode .precinto-modal .btn-secondary,
    body.dark-mode .precinto-modal .btn-secondary,
    [data-theme="dark"] .precinto-modal .btn-secondary {
        --bs-btn-color: #f8fafc;
        --bs-btn-bg: #334155;
        --bs-btn-border-color: #475569;
        --bs-btn-hover-color: #ffffff;
        --bs-btn-hover-bg: #475569;
        --bs-btn-hover-border-color: #64748b;
    }
</style>
