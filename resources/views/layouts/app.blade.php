<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8"/>
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>@yield('title', 'Dashboard') — Guest Tracker</title>
    <link rel="preconnect" href="https://fonts.googleapis.com"/>
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin/>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700&family=JetBrains+Mono:wght@300;400;500&display=swap" rel="stylesheet"/>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@tabler/icons-webfont@3.19.0/dist/tabler-icons.min.css"/>
    <link rel="icon" type="image/png" href="/favicon.png">
    <link rel="apple-touch-icon" sizes="180x180" href="/apple-touch-icon.png">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <style>
        *,*::before,*::after{box-sizing:border-box;margin:0;padding:0;-webkit-tap-highlight-color:transparent;}

        /* Author rules like `.autoset{display:flex}` otherwise beat the UA
           default for [hidden], leaving "hidden" elements on screen. */
        [hidden]{display:none!important;}

        html{height:100%;font-family:'Plus Jakarta Sans',sans-serif;}
        body{height:100%;min-height:100dvh;font-family:'Plus Jakarta Sans',sans-serif;background:var(--surface-2);color:var(--ink);display:flex;overflow:hidden;}

        @include('partials.tokens')

        /* ── Sidebar ── */
        .sidebar{
            width:var(--sidebar-w);height:100dvh;
            background:var(--surface);border-right:1px solid var(--border);
            display:flex;flex-direction:column;flex-shrink:0;
            position:fixed;left:0;top:0;z-index:200;
            transition:transform var(--t);
            padding-top:env(safe-area-inset-top);
        }
        .sidebar-brand{height:var(--header-h);display:flex;align-items:center;gap:var(--s-2);padding:0 var(--s-4);border-bottom:1px solid var(--border);flex-shrink:0;}
        .sidebar-logo{height:36px;width:auto;object-fit:contain;}
        .sidebar-nav{flex:1;padding:var(--s-2);overflow-y:auto;}
        .nav-label{font-size:var(--fs-2xs);font-weight:700;color:var(--ink-4);text-transform:uppercase;letter-spacing:.1em;padding:var(--s-2) var(--s-2) var(--s-1);}
        .nav-label + .nav-label,.nav-item + .nav-label{margin-top:var(--s-2);}
        .nav-item{
            display:flex;align-items:center;gap:var(--s-2);padding:var(--s-2) var(--s-3);
            border-radius:var(--r-sm);font-size:var(--fs-md);font-weight:400;
            color:var(--ink-2);text-decoration:none;cursor:pointer;
            transition:all var(--t);margin-bottom:1px;min-height:44px;
        }
        .nav-item:hover{background:var(--surface-2);color:var(--ink);}
        .nav-item:active{background:var(--brand-light);}
        .nav-item.active{background:var(--brand-light);color:var(--brand);font-weight:600;}
        .nav-item .ti{font-size:var(--ic-lg);flex-shrink:0;}
        .nav-badge{margin-left:auto;font-size:var(--fs-xs);font-weight:600;background:var(--brand-light);color:var(--brand);padding:1px 7px;border-radius:20px;}
        .nav-badge-danger{background:var(--danger-bg);color:var(--danger);}
        .sidebar-footer{padding:var(--s-2);border-top:1px solid var(--border);padding-bottom:max(var(--s-2),env(safe-area-inset-bottom));}
        .user-row{display:flex;align-items:center;gap:var(--s-2);padding:var(--s-2);border-radius:var(--r-sm);cursor:pointer;transition:background var(--t);}
        .user-row:hover{background:var(--surface-2);}
        .user-av{width:32px;height:32px;border-radius:50%;background:var(--brand);color:var(--surface);font-size:var(--fs-md);font-weight:700;display:flex;align-items:center;justify-content:center;flex-shrink:0;}
        .user-meta{flex:1;min-width:0;}
        .user-name{font-size:var(--fs-md);font-weight:600;color:var(--ink);}
        .user-role{font-size:var(--fs-xs);color:var(--ink-3);}
        .user-action{display:flex;align-items:center;background:none;border:none;cursor:pointer;color:var(--ink-4);padding:var(--s-1);transition:color var(--t);}
        .user-action:hover{color:var(--brand);}
        .user-action .ti{font-size:var(--ic-lg);}

        /* ── Sidebar overlay ── */
        .sidebar-overlay{display:none;position:fixed;inset:0;background:rgba(0,0,0,.45);z-index:199;}
        .sidebar-overlay.show{display:block;}

        /* ── Main wrap ── */
        .main-wrap{
            margin-left:var(--sidebar-w);flex:1;height:100dvh;
            display:flex;flex-direction:column;overflow:hidden;min-width:0;
        }

        /* ── Topbar ── */
        .topbar{
            min-height:var(--header-h);
            background:var(--surface);border-bottom:1px solid var(--border);
            display:flex;align-items:center;
            padding:0 var(--s-4);
            padding-top:env(safe-area-inset-top);
            gap:var(--s-2);flex-shrink:0;
            overflow-x:auto;-webkit-overflow-scrolling:touch;flex-wrap:nowrap;
        }
        .topbar::-webkit-scrollbar{display:none;}
        .topbar-title{
            font-size:var(--fs-lg);font-weight:700;color:var(--ink);
            flex-shrink:0;letter-spacing:-.3px;
            white-space:nowrap;
        }
        .topbar-sub{font-size:var(--fs-sm);color:var(--ink-3);font-weight:400;}
        .topbar-actions{display:flex;align-items:center;gap:var(--s-1);flex-shrink:0;margin-left:auto;}
        .menu-toggle{display:none;background:none;border:none;cursor:pointer;color:var(--ink-2);font-size:var(--ic-xl);padding:var(--s-1);flex-shrink:0;min-width:44px;min-height:44px;align-items:center;justify-content:center;}

        /* ── Page body ── */
        .page-body{
            flex:1;overflow-y:auto;padding:var(--page-pad);
            -webkit-overflow-scrolling:touch;
            scroll-behavior:smooth;
            padding-bottom:calc(var(--page-pad) + env(safe-area-inset-bottom));
        }

        /* ── Page containers. Two widths, applied everywhere, so every screen
             lines up on the same left edge. ── */
        .page-form{max-width:var(--w-form);}
        .page-slim{max-width:var(--w-slim);}

        /* Vertical rhythm between sections — replaces per-card margins. */
        .stack{display:flex;flex-direction:column;gap:var(--gutter);}

        /* ── Buttons ── */
        .btn{display:inline-flex;align-items:center;gap:var(--s-1);padding:9px var(--s-4);border-radius:var(--r-sm);font-family:inherit;font-size:var(--fs-sm);font-weight:600;cursor:pointer;border:none;transition:all var(--t);text-decoration:none;white-space:nowrap;min-height:40px;}
        .btn .ti{font-size:var(--ic-md);}
        .btn:active{transform:scale(.97);}
        .btn-primary{background:var(--brand);color:var(--surface);box-shadow:0 1px 3px rgba(26,92,204,.3);}
        .btn-primary:hover{background:var(--brand-dark);}
        .btn-secondary{background:var(--surface);color:var(--ink-2);border:1px solid var(--border);}
        .btn-secondary:hover{background:var(--surface-2);border-color:var(--ink-4);}
        .btn-danger{background:var(--danger-bg);color:var(--danger);border:1px solid var(--danger-border);}
        .btn-danger:hover{background:var(--danger-bg-2);}
        .btn-success{background:var(--success-bg);color:var(--success);border:1px solid var(--success-border);}
        .btn-danger-solid{background:var(--danger);color:var(--surface);}
        .btn-danger-solid:hover{background:#A82224;}
        .btn-sm{padding:7px var(--s-3);font-size:var(--fs-sm);min-height:36px;}
        .btn-xs{padding:var(--s-1) var(--s-2);font-size:var(--fs-sm);min-height:28px;}
        .btn-lg{padding:11px var(--s-5);font-size:var(--fs-lg);min-height:46px;}
        .btn-icon{padding:0;width:40px;height:40px;justify-content:center;flex-shrink:0;}
        .btn-sm.btn-icon{width:36px;height:36px;}
        .btn-xs.btn-icon{width:28px;height:28px;}
        .btn-xs .ti{font-size:var(--ic-sm);}

        /* Submit / cancel pair — the same shape on every form. */
        .form-actions{display:flex;align-items:center;gap:var(--s-2);}
        .form-actions.is-sticky{position:sticky;bottom:0;padding:var(--s-3) 0;
                                background:linear-gradient(to top,var(--surface-2) 70%,transparent);}

        /* ── Cards ── */
        .card{background:var(--surface);border:1px solid var(--border);border-radius:var(--r-lg);box-shadow:var(--shadow-sm);}
        .card-header{padding:var(--s-3) var(--s-4);border-bottom:1px solid var(--border-light);display:flex;align-items:center;gap:var(--s-2);}
        .card-header > .ti{font-size:var(--ic-md);color:var(--ink-3);flex-shrink:0;}
        .card-title{font-size:var(--fs-md);font-weight:700;color:var(--ink);flex:1;letter-spacing:-.2px;}
        .card-head-text{flex:1;min-width:0;}
        .card-head-text .card-title{flex:none;}
        .card-sub{font-size:var(--fs-sm);color:var(--ink-3);font-weight:400;}
        .card-body{padding:var(--s-4);}
        .card-body.is-flush{padding:0;}
        .card.is-brand{border-color:var(--brand);}
        .card.is-warning{border-color:var(--warning-border);}
        .card-header.is-warning{background:var(--warning-tint);}
        .card-header.is-warning > .ti,.card-header.is-warning .card-title{color:var(--warning);}

        /* ── Stat tiles. One implementation, used by the dashboard and by
             Attendance — they were two copies of the same component. ── */
        .stat-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:var(--gutter);}
        .stat-card{background:var(--surface);border:1px solid var(--border);border-radius:var(--r-lg);padding:var(--s-4);box-shadow:var(--shadow-sm);transition:transform var(--t),box-shadow var(--t);text-decoration:none;display:block;}
        a.stat-card:hover{transform:translateY(-2px);box-shadow:var(--shadow-md);}
        .stat-icon{width:36px;height:36px;border-radius:var(--r-sm);display:flex;align-items:center;justify-content:center;font-size:var(--ic-lg);margin-bottom:var(--s-2);background:var(--surface-3);color:var(--ink-3);}
        .stat-icon.is-brand{background:var(--brand-light);color:var(--brand);}
        .stat-icon.is-success{background:var(--success-bg);color:var(--success);}
        .stat-icon.is-warning{background:var(--warning-bg);color:var(--warning);}
        .stat-icon.is-pink{background:var(--pink-bg);color:var(--pink);}
        .stat-value{font-size:var(--fs-4xl);font-weight:700;color:var(--ink);line-height:1;margin-bottom:var(--s-1);letter-spacing:-.8px;}
        .stat-value.is-success{color:var(--success);}
        .stat-value.is-brand{color:var(--brand);}
        .stat-value.is-muted{color:var(--ink-3);}
        .stat-label{font-size:var(--fs-sm);color:var(--ink-3);}
        .stat-delta{font-size:var(--fs-xs);margin-top:var(--s-1);color:var(--ink-3);display:flex;align-items:center;gap:3px;}
        .stat-delta .ti{font-size:var(--ic-2xs);}
        .stat-card.is-field{display:flex;align-items:center;}

        /* ── Forms ── */
        .form-grid{display:grid;grid-template-columns:1fr 1fr;gap:var(--gutter);}
        .col-span-2{grid-column:1/-1;}
        .form-group{display:flex;flex-direction:column;gap:5px;}
        .form-label{font-size:var(--fs-sm);font-weight:600;color:var(--ink-2);}
        .req{color:var(--danger);margin-left:2px;}
        .form-control{width:100%;padding:10px var(--s-3);background:var(--surface);border:1.5px solid var(--border);border-radius:var(--r-sm);font-family:inherit;font-size:var(--fs-md);color:var(--ink);transition:border-color var(--t),box-shadow var(--t);outline:none;appearance:none;min-height:44px;}
        .form-control::placeholder{color:var(--ink-4);}
        .form-control:focus{border-color:var(--brand);box-shadow:0 0 0 3px rgba(26,92,204,.12);}
        .form-control.is-compact{min-height:36px;padding:6px var(--s-2);font-size:var(--fs-sm);}
        textarea.form-control{resize:vertical;min-height:88px;line-height:1.55;}
        select.form-control{background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' viewBox='0 0 24 24' fill='none' stroke='%235E7490' stroke-width='2'%3E%3Cpolyline points='6,9 12,15 18,9'%3E%3C/polyline%3E%3C/svg%3E");background-repeat:no-repeat;background-position:right 12px center;padding-right:32px;cursor:pointer;}
        .form-hint{font-size:var(--fs-xs);color:var(--ink-3);}
        .form-hint a,.form-link{color:var(--brand);}
        .section-badge{width:26px;height:26px;border-radius:50%;background:var(--brand);color:var(--surface);font-size:var(--fs-xs);font-weight:700;display:flex;align-items:center;justify-content:center;flex-shrink:0;}
        .gender-picker{display:flex;gap:var(--s-1);}
        .gender-opt{flex:1;padding:10px var(--s-1);border:1.5px solid var(--border);border-radius:var(--r-sm);text-align:center;cursor:pointer;font-size:var(--fs-md);font-weight:500;color:var(--ink-3);transition:all var(--t);user-select:none;min-height:44px;display:flex;align-items:center;justify-content:center;}
        .gender-opt:hover{border-color:var(--ink-4);color:var(--ink-2);}
        .gender-opt.sel{border-color:var(--brand);background:var(--brand-light);color:var(--brand);}
        /* Boxed checkbox row — staff form, user form, "just visiting" toggle. */
        .opt-row{display:flex;align-items:flex-start;gap:var(--s-2);padding:var(--s-3);border:1.5px solid var(--border);
                 border-radius:var(--r-sm);background:var(--surface-2);cursor:pointer;font-size:var(--fs-md);
                 color:var(--ink-2);user-select:none;}
        .opt-row:hover{border-color:var(--brand);}
        .opt-row input[type=checkbox]{width:16px;height:16px;accent-color:var(--brand);cursor:pointer;flex-shrink:0;margin-top:1px;}
        .opt-sub{display:block;font-size:var(--fs-sm);color:var(--ink-3);font-weight:400;margin-top:2px;}

        /* ── Badges ── */
        .badge{display:inline-flex;align-items:center;gap:var(--s-1);padding:3px 9px;border-radius:20px;font-size:var(--fs-sm);font-weight:600;}
        .badge .ti{font-size:var(--ic-2xs);}
        .badge-blue{background:var(--brand-light);color:var(--brand);}
        .badge-pink{background:var(--pink-bg);color:var(--pink);}
        .badge-gray{background:var(--surface-3);color:var(--ink-3);}
        .badge-green{background:var(--success-bg);color:var(--success);}
        .badge-orange{background:var(--warning-bg);color:var(--warning);}
        .badge-red{background:var(--danger-bg);color:var(--danger);}
        .badge-solid-red{background:var(--danger);color:var(--surface);}

        /* ── Table ── */
        .data-table{width:100%;border-collapse:collapse;font-size:var(--fs-md);}
        .data-table th{padding:var(--s-3);text-align:left;font-size:var(--fs-2xs);font-weight:700;color:var(--ink-3);text-transform:uppercase;letter-spacing:.08em;background:var(--surface-2);border-bottom:1px solid var(--border);white-space:nowrap;}
        .data-table td{padding:var(--s-3);border-bottom:1px solid var(--border-light);color:var(--ink-2);vertical-align:middle;}
        .data-table tr:last-child td{border-bottom:none;}
        .data-table tbody tr{transition:background 100ms;}
        .data-table tbody tr.is-clickable{cursor:pointer;}
        .data-table tbody tr:hover td{background:var(--brand-pale);}
        .data-table tbody tr:active td{background:var(--brand-light);}
        .col-name{font-weight:600;color:var(--ink)!important;}
        .col-mono{font-family:var(--mono);font-size:var(--fs-sm)!important;}
        .col-sm{font-size:var(--fs-sm);}
        .col-muted{font-size:var(--fs-sm);color:var(--ink-3);}
        .col-actions{text-align:center;}
        .th-actions{text-align:center;width:120px;}
        .th-actions-wide{text-align:center;width:170px;}
        /* Action clusters sit on one rhythm whether in a table or a list row. */
        .action-group{display:flex;gap:var(--s-1);justify-content:center;}
        .table-scroll{overflow-x:auto;}
        /* Name + avatar cell, shared by the staff and user tables. */
        .cell-person{display:flex;align-items:center;gap:var(--s-2);}
        .avatar-sm{width:30px;height:30px;border-radius:50%;background:var(--surface-3);color:var(--ink-3);font-size:var(--fs-sm);font-weight:700;display:flex;align-items:center;justify-content:center;flex-shrink:0;}
        .avatar-sm.is-brand{background:var(--brand);color:var(--surface);}
        .avatar-lg{width:52px;height:52px;border-radius:50%;background:var(--brand);color:var(--surface);font-size:var(--fs-2xl);font-weight:700;display:flex;align-items:center;justify-content:center;flex-shrink:0;}

        /* ── Pagination ── */
        .pagination-bar{padding:var(--s-3) var(--s-4);border-top:1px solid var(--border-light);}
        .pagination-nav{display:flex;align-items:center;gap:var(--s-1);flex-wrap:wrap;}
        .pag-gap{padding:0 var(--s-1);color:var(--ink-4);font-size:var(--fs-sm);}
        .pag-btn{min-width:30px;height:30px;padding:0 6px;display:flex;align-items:center;justify-content:center;border-radius:var(--r-sm);border:1px solid var(--border);font-size:var(--fs-sm);color:var(--ink-2);cursor:pointer;background:var(--surface);transition:all var(--t);text-decoration:none;}
        .pag-btn:hover{background:var(--surface-2);}
        .pag-btn.active{background:var(--brand);color:var(--surface);border-color:var(--brand);}
        .pag-btn.is-disabled{opacity:.4;cursor:default;}
        .pag-btn .ti{font-size:var(--fs-sm);}
        .pag-info{font-size:var(--fs-sm);color:var(--ink-3);margin-left:auto;}

        /* ── Filters ── */
        .filter-bar{display:flex;align-items:center;gap:var(--s-2);flex-wrap:wrap;margin-bottom:var(--s-3);}
        .filter-bar-label{font-size:var(--fs-sm);color:var(--ink-3);font-weight:600;align-self:center;}
        .filter-chip{padding:var(--s-2) var(--s-3);border-radius:20px;font-size:var(--fs-sm);font-weight:500;border:1.5px solid var(--border);cursor:pointer;color:var(--ink-3);background:var(--surface);transition:all var(--t);text-decoration:none;min-height:38px;display:inline-flex;align-items:center;gap:var(--s-1);}
        .filter-chip:hover{border-color:var(--ink-4);color:var(--ink-2);}
        .filter-chip.active{background:var(--brand);color:var(--surface);border-color:var(--brand);}
        .filter-chip .ti{font-size:var(--ic-xs);}
        .filter-date{width:auto;min-height:38px;padding:var(--s-2) var(--s-3);font-size:var(--fs-sm);}
        /* One search field definition — every screen used its own before. */
        .search-wrap{position:relative;flex:1;max-width:260px;min-width:160px;margin-left:auto;}
        .search-wrap .ti{position:absolute;left:var(--s-2);top:50%;transform:translateY(-50%);font-size:var(--ic-md);color:var(--ink-4);pointer-events:none;}
        .search-wrap input{width:100%;padding:var(--s-2) var(--s-3) var(--s-2) var(--s-6);border:1.5px solid var(--border);border-radius:var(--r-sm);font-family:inherit;font-size:var(--fs-md);color:var(--ink);background:var(--surface);outline:none;transition:border-color var(--t),box-shadow var(--t);min-height:38px;}
        .search-wrap input:focus{border-color:var(--brand);box-shadow:0 0 0 3px rgba(26,92,204,.12);}

        /* ── Charts ── */
        .chart-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(230px,1fr));gap:var(--gutter);}
        .mini-chart{display:flex;flex-direction:column;gap:var(--s-2);}
        .chart-row{display:flex;align-items:center;gap:var(--s-2);font-size:var(--fs-sm);}
        .chart-lbl{width:72px;text-align:right;color:var(--ink-3);flex-shrink:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;}
        .chart-track{flex:1;background:var(--surface-3);border-radius:4px;height:20px;overflow:hidden;}
        .chart-fill{height:100%;border-radius:4px;display:flex;align-items:center;padding-left:7px;font-size:var(--fs-xs);color:var(--surface);font-weight:600;min-width:2px;}
        .fill-blue{background:var(--brand);}
        .fill-pink{background:var(--pink-fill);}
        .fill-gray{background:var(--ink-3);}
        .fill-teal{background:var(--teal);}
        .fill-orange{background:#D97706;}
        .chart-empty{font-size:var(--fs-sm);color:var(--ink-4);text-align:center;padding:var(--s-3) 0;}

        /* ── List row. One row component; .wl-row, .reg-row, .card-row,
             .req-row and .dupe-row were five copies of this. ── */
        .list-row{display:flex;align-items:flex-start;gap:var(--s-3);padding:var(--s-3) var(--s-4);border-bottom:1px solid var(--border-light);}
        .list-row:last-child{border-bottom:none;}
        .list-row.is-center{align-items:center;}
        .list-row.is-hoverable:hover{background:var(--surface-2);}
        .list-row.is-pending{background:var(--warning-tint);}
        .list-row-av{width:34px;height:34px;border-radius:50%;background:var(--brand-light);color:var(--brand);font-size:var(--fs-md);font-weight:700;display:flex;align-items:center;justify-content:center;flex-shrink:0;}
        .list-row-av.is-success{background:var(--success-bg);color:var(--success);}
        .list-row-av.is-danger{background:var(--danger-bg);color:var(--danger);}
        .list-row-av.is-warning{background:var(--warning-bg);color:var(--warning);}
        .list-row-main{flex:1;min-width:0;}
        .list-row-title{font-size:var(--fs-md);font-weight:700;color:var(--ink);display:flex;align-items:center;gap:var(--s-1);flex-wrap:wrap;}
        .list-row-title a{color:inherit;text-decoration:none;}
        .list-row-title a:hover{color:var(--brand);}
        .list-row-meta{font-size:var(--fs-xs);color:var(--ink-3);margin-top:2px;}
        .list-row-meta.is-faint{color:var(--ink-4);}
        .list-row-body{font-size:var(--fs-sm);color:var(--ink-2);margin-top:var(--s-1);white-space:pre-line;}
        .list-row-actions{display:flex;align-items:center;gap:var(--s-1);flex-shrink:0;}
        .mono-chip{min-width:56px;height:38px;padding:0 var(--s-2);display:flex;align-items:center;justify-content:center;
                   border-radius:var(--r-sm);background:var(--surface-2);border:1.5px solid var(--border);
                   font-family:var(--mono);font-size:var(--fs-lg);font-weight:700;color:var(--ink-2);flex-shrink:0;}
        .mono-chip.is-out{background:var(--brand-light);border-color:var(--brand);color:var(--brand);}
        .mono-chip.is-dead{opacity:.5;text-decoration:line-through;}
        .mono{font-family:var(--mono);}
        @media(max-width:640px){
            .list-row{flex-wrap:wrap;}
            .list-row-actions{width:100%;justify-content:flex-end;margin-top:var(--s-2);}
        }

        /* ── Notes / explainer strips ── */
        /* Explainer strip above a list. Carries the same bottom margin as
           .filter-bar so the two stack on one rhythm. */
        .note{display:flex;align-items:flex-start;gap:var(--s-2);padding:var(--s-3) var(--s-4);border:1px solid var(--border);
              background:var(--surface-2);border-radius:var(--r-sm);font-size:var(--fs-sm);color:var(--ink-3);
              margin-bottom:var(--s-3);}
        .note > .ti{font-size:var(--ic-md);flex-shrink:0;margin-top:1px;}
        .note-info{background:var(--brand-pale);border-color:var(--brand-light);color:var(--ink-2);}
        .note-info > .ti{color:var(--brand);}
        .note-warning{background:var(--warning-tint);border:1.5px solid var(--warning-border);color:var(--warning-ink);}
        .note-footer{margin:var(--s-3) 0 0;border:none;background:none;padding:0;}
        .stack > .note{margin-bottom:0;}

        /* ── Banner. Sits at the top of a record and cannot be missed. ── */
        .banner{display:flex;align-items:flex-start;gap:var(--s-3);padding:var(--s-3) var(--s-4);border-radius:var(--r-lg);border:2px solid;}
        .banner-danger{background:var(--danger-bg);border-color:var(--danger);}
        .banner-danger > .ti{font-size:var(--ic-2xl);color:var(--danger);flex-shrink:0;}
        .banner-danger .banner-title{color:var(--danger);}
        .banner-main{flex:1;min-width:0;}
        .banner-title{font-size:var(--fs-lg);font-weight:800;}
        .banner-body{font-size:var(--fs-md);color:var(--ink);margin-top:3px;white-space:pre-line;}
        .banner-meta{font-size:var(--fs-xs);color:var(--ink-3);margin-top:var(--s-1);}
        .banner-actions{display:flex;gap:var(--s-1);flex-shrink:0;flex-wrap:wrap;}
        @media(max-width:600px){ .banner{flex-wrap:wrap;} }

        /* ── Modal. Five hand-rolled copies collapsed into one. ── */
        .modal{display:none;position:fixed;inset:0;z-index:1000;align-items:center;justify-content:center;padding:var(--s-4);}
        .modal.is-open{display:flex;}
        .modal-backdrop{position:absolute;inset:0;background:var(--overlay);}
        .modal-panel{position:relative;background:var(--surface);border-radius:var(--r-lg);padding:var(--s-5);
                     max-width:420px;width:100%;max-height:88vh;overflow-y:auto;box-shadow:var(--shadow-lg);}
        .modal-panel.is-narrow{max-width:400px;text-align:center;}
        .modal-panel.is-wide{max-width:520px;}
        .modal-mark{width:52px;height:52px;border-radius:50%;display:flex;align-items:center;justify-content:center;
                    margin:0 auto var(--s-4);font-size:var(--fs-2xl);background:var(--danger-bg);color:var(--danger);}
        .modal-title{font-size:var(--fs-xl);font-weight:700;color:var(--ink);margin-bottom:var(--s-1);}
        .modal-title.is-danger{color:var(--danger);}
        .modal-sub{font-size:var(--fs-md);color:var(--ink-3);margin-bottom:var(--s-4);}
        .modal-warn{font-size:var(--fs-sm);color:var(--danger);margin-bottom:var(--s-5);}
        .modal-actions{display:flex;gap:var(--s-2);margin-top:var(--s-4);}
        .modal-actions .btn,.modal-actions form{flex:1;}
        .modal-actions form .btn{width:100%;justify-content:center;}
        .modal-actions > .btn{justify-content:center;}

        /* ── Misc ── */
        .empty-state{text-align:center;padding:var(--s-7) var(--s-5);color:var(--ink-3);}
        .empty-state .ti{font-size:var(--ic-hero);display:block;margin-bottom:var(--s-2);color:var(--ink-4);}
        .empty-state .ti.is-success{color:var(--success);}
        .empty-state h3{font-size:var(--fs-lg);font-weight:600;color:var(--ink-2);margin-bottom:var(--s-1);}
        .empty-state p{font-size:var(--fs-md);color:var(--ink-3);}
        .empty-state a{color:var(--brand);}
        .empty-state.is-compact{padding:var(--s-5);}
        .detail-field{padding:var(--s-3) 0;border-bottom:1px solid var(--border-light);}
        .detail-field:last-child{border-bottom:none;}
        .detail-lbl{font-size:var(--fs-xs);font-weight:700;color:var(--ink-3);text-transform:uppercase;letter-spacing:.07em;margin-bottom:var(--s-1);}
        .detail-val{font-size:var(--fs-md);color:var(--ink-2);line-height:1.6;white-space:pre-line;}
        .detail-val a{color:var(--brand);}
        /* Two detail fields side by side, with the divider handled here rather
           than by a padding/border pair repeated on every field. */
        .detail-grid{display:grid;grid-template-columns:1fr 1fr;gap:0;}
        .detail-grid > .detail-field:nth-child(odd){padding-right:var(--s-4);}
        .detail-grid > .detail-field:nth-child(even){padding-left:var(--s-4);border-left:1px solid var(--border-light);}
        .detail-grid > .col-span-2{padding-left:0;padding-right:0;border-left:none;}
        @media(max-width:600px){
            .detail-grid{grid-template-columns:1fr;}
            .detail-grid > .detail-field{padding-left:0;padding-right:0;border-left:none;}
        }
        .divider{height:1px;background:var(--border-light);margin:var(--s-4) 0;}
        .eyebrow{font-size:var(--fs-xs);font-weight:700;color:var(--ink-3);text-transform:uppercase;letter-spacing:.07em;margin-bottom:var(--s-2);}
        .alert{padding:10px var(--s-3);border-radius:var(--r-sm);font-size:var(--fs-md);margin-bottom:var(--s-4);display:flex;align-items:center;gap:var(--s-2);}
        .alert-success{background:var(--success-bg);color:var(--success);border:1px solid var(--success-border);}
        .alert-danger{background:var(--danger-bg);color:var(--danger);border:1px solid var(--danger-border);}
        .alert-info{background:var(--brand-light);color:var(--brand);border:1px solid var(--brand-border);}
        .is-invalid{border-color:var(--danger)!important;}
        .invalid-feedback{font-size:var(--fs-xs);color:var(--danger);margin-top:3px;}

        /* ── Toasts ── */
        .toast-stack{position:fixed;bottom:var(--s-4);right:var(--s-4);z-index:9999;display:flex;flex-direction:column;gap:var(--s-2);max-width:calc(100vw - 2 * var(--s-4));}
        .toast-msg{padding:var(--s-3) var(--s-4);border-radius:var(--r-md);font-size:var(--fs-lg);font-weight:500;color:var(--surface);
                   display:flex;align-items:center;gap:var(--s-2);box-shadow:var(--shadow-md);}
        .toast-msg .ti{font-size:var(--ic-lg);flex-shrink:0;}
        .toast-success{background:var(--success);}
        .toast-info{background:var(--brand);}
        .toast-error{background:var(--danger);}
        .toast-warning{background:var(--warning);}
        .toast-center{position:fixed;bottom:var(--s-4);left:50%;transform:translateX(-50%);z-index:9999;max-width:90vw;}
        .toast-title{font-weight:700;}
        .toast-detail{font-size:var(--fs-sm);opacity:.85;}
        .toast-dismiss{margin-left:auto;background:rgba(255,255,255,.2);border:none;color:var(--surface);border-radius:var(--r-sm);
                       padding:6px 10px;cursor:pointer;font-size:var(--fs-sm);min-height:36px;}
        ::-webkit-scrollbar{width:4px;height:4px;}
        ::-webkit-scrollbar-track{background:transparent;}
        ::-webkit-scrollbar-thumb{background:var(--border);border-radius:10px;}

        .notif-bell-wrap{position:relative;}
        .notif-bell-btn{
            position:relative;background:none;border:none;cursor:pointer;
            color:var(--ink-2);font-size:var(--ic-lg);padding:var(--s-2);border-radius:var(--r-sm);
            display:flex;align-items:center;justify-content:center;
            min-width:40px;min-height:40px;transition:background var(--t);
        }
        .notif-bell-btn:hover{background:var(--surface-2);}
        .notif-badge{
            position:absolute;top:2px;right:2px;
            background:var(--danger);color:var(--surface);
            font-size:var(--fs-2xs);font-weight:700;
            min-width:16px;height:16px;border-radius:50%;
            display:flex;align-items:center;justify-content:center;
            padding:0 3px;
        }
        .notif-dropdown{
            display:none;position:absolute;top:calc(100% + var(--s-2));right:0;
            width:320px;max-width:calc(100vw - var(--s-5));
            background:var(--surface);border:1px solid var(--border);
            border-radius:var(--r-lg);box-shadow:var(--shadow-lg);
            z-index:500;overflow:hidden;
        }
        .notif-dropdown.open{display:block;}
        .notif-dropdown-header{
            display:flex;align-items:center;justify-content:space-between;
            padding:var(--s-3) var(--s-4);border-bottom:1px solid var(--border-light);
            font-size:var(--fs-md);font-weight:700;color:var(--ink);
        }
        .notif-mark-all{background:none;border:none;color:var(--brand);font-size:var(--fs-sm);font-weight:600;cursor:pointer;}
        .notif-list{max-height:360px;overflow-y:auto;}
        .notif-item{
            display:flex;gap:var(--s-2);padding:var(--s-3) var(--s-4);
            border-bottom:1px solid var(--border-light);
            cursor:pointer;transition:background var(--t);
            text-decoration:none;
        }
        .notif-item:hover{background:var(--surface-2);}
        .notif-item.unread{background:var(--brand-pale);}
        .notif-icon{
            width:32px;height:32px;border-radius:50%;flex-shrink:0;
            display:flex;align-items:center;justify-content:center;font-size:var(--ic-md);
        }
        .notif-icon.today{background:var(--danger-bg);color:var(--danger);}
        .notif-icon.tomorrow{background:var(--warning-bg);color:var(--warning);}
        .notif-text{flex:1;min-width:0;}
        .notif-msg{font-size:var(--fs-md);color:var(--ink-2);line-height:1.4;}
        .notif-time{font-size:var(--fs-xs);color:var(--ink-3);margin-top:2px;}
        .notif-empty{padding:var(--s-6) var(--s-4);text-align:center;color:var(--ink-3);font-size:var(--fs-md);}
        .notif-empty .ti{font-size:var(--ic-2xl);display:block;margin-bottom:var(--s-1);}

        @media(max-width:480px){
            .notif-dropdown{position:fixed;top:auto;right:var(--s-2);left:var(--s-2);width:auto;}
        }


        /* ════════════════════════════════════════
           RESPONSIVE BREAKPOINTS
           ════════════════════════════════════════ */

        /* ── Tablet + phone (sidebar collapses) ── */
        @media(max-width:1024px){
            .sidebar{transform:translateX(-100%);}
            .sidebar.open{transform:translateX(0);box-shadow:var(--shadow-lg);}
            .main-wrap{margin-left:0;}
            .menu-toggle{display:flex;}

            /* Larger tap targets */
            .btn-sm{padding:var(--s-2) var(--s-3);min-height:40px;}
            .btn-icon{width:40px;height:40px;}
            .filter-chip{min-height:40px;}
            .nav-item{padding:11px var(--s-3);min-height:48px;}

            /* Topbar */
            .topbar{padding:0 var(--s-2);padding-top:env(safe-area-inset-top);}
            .topbar-sub{display:none;}
            .topbar-title{font-size:var(--fs-md);}
            .btn-text{display:none;}
        }

        /* ── Phone portrait ── */
        @media(max-width:600px){
            :root{--page-pad:var(--s-3);--gutter:var(--s-2);}
            .stat-grid{grid-template-columns:1fr 1fr;}
            .stat-value{font-size:var(--fs-3xl);}
            .form-grid{grid-template-columns:1fr;}
            .col-span-2{grid-column:1;}
            .topbar-title{font-size:var(--fs-md);}
            .modal{padding:var(--s-3);}
            .modal-panel{padding:var(--s-4);}
        }

        /* ── Very small phones ── */
        @media(max-width:380px){
            .filter-chip{padding:6px var(--s-2);font-size:var(--fs-xs);}
        }

        /* ── Touch feedback everywhere ── */
        .btn:active{transform:scale(.97);}
        .nav-item:active{background:var(--brand-light);}
        .filter-chip:active{opacity:.85;}

        /* ── Print. Only the record content survives. ── */
        @media print{
            .sidebar,.sidebar-overlay,.topbar,.topbar-actions,.menu-toggle,
            .btn,.modal,.toast-stack{display:none!important;}
            html,body{height:auto!important;overflow:visible!important;background:var(--surface)!important;}
            .main-wrap{margin-left:0!important;height:auto!important;overflow:visible!important;display:block!important;}
            .page-body{padding:var(--s-4)!important;overflow:visible!important;height:auto!important;display:block!important;}
            .card{box-shadow:none!important;border:1px solid var(--border)!important;break-inside:avoid;page-break-inside:avoid;}
            .card-body,.card-header{padding:var(--s-3)!important;}
            .detail-field{break-inside:avoid;page-break-inside:avoid;}
            .main-wrap::before{
                content:'Guest Tracker — Visitor Record';
                display:block!important;font-size:var(--fs-lg);font-weight:700;color:var(--ink);
                padding-bottom:var(--s-2);border-bottom:2px solid var(--brand);margin-bottom:var(--s-4);
            }
            @page{margin:15mm 12mm;size:A4;}
        }
    </style>
    @stack('styles')
</head>
<body>

<div class="sidebar-overlay" id="sidebarOverlay"
     onclick="this.classList.remove('show');document.getElementById('sidebar').classList.remove('open');"></div>

<aside class="sidebar" id="sidebar">
    <div class="sidebar-brand">
        <img src="/logo.png" alt="Guest Tracker" class="sidebar-logo">
    </div>
    <nav class="sidebar-nav">
        <div class="nav-label">Menu</div>
        <a href="{{ route('dashboard') }}" class="nav-item {{ request()->routeIs('dashboard') ? 'active' : '' }}">
            <i class="ti ti-layout-dashboard"></i> Dashboard
        </a>
        <a href="{{ route('clients.create') }}" class="nav-item {{ request()->routeIs('clients.create') ? 'active' : '' }}">
            <i class="ti ti-user-plus"></i> New Entry
        </a>
        <a href="{{ route('clients.index') }}" class="nav-item {{ request()->routeIs('clients.index') ? 'active' : '' }}">
            <i class="ti ti-users"></i> All Guests
            <span class="nav-badge">{{ $nav["clients"] }}</span>
        </a>
        <div class="nav-label">Reports</div>
        <a href="{{ route('visits.index') }}" class="nav-item {{ request()->routeIs('visits.*') ? 'active' : '' }}">
            <i class="ti ti-door-enter"></i> Attendance
        </a>
        <a href="{{ route('regulars.index') }}" class="nav-item {{ request()->routeIs('regulars.*') ? 'active' : '' }}">
            <i class="ti ti-repeat"></i> Regulars
        </a>
        <a href="{{ route('interviews.index') }}" class="nav-item {{ request()->routeIs('interviews.*') ? 'active' : '' }}">
            <i class="ti ti-user-search"></i> Interviews
        </a>
        <a href="{{ route('blacklist.index') }}" class="nav-item {{ request()->routeIs('blacklist.*') ? 'active' : '' }}">
            <i class="ti ti-shield-exclamation"></i> Watchlist
            @if($nav['flagsPending'])
                <span class="nav-badge nav-badge-danger">{{ $nav['flagsPending'] }}</span>
            @endif
        </a>
        @php $cardsOut = $nav["cardsOut"]; @endphp
        <a href="{{ route('id-cards.index') }}" class="nav-item {{ request()->routeIs('id-cards.*') ? 'active' : '' }}">
            <i class="ti ti-id"></i> ID Cards
            @if($cardsOut)
                <span class="nav-badge">{{ $cardsOut }}</span>
            @endif
        </a>
        @if($nav['isStakeholder'])
            <a href="{{ route('stakeholder.index') }}" class="nav-item {{ request()->routeIs('stakeholder.*') ? 'active' : '' }}">
                <i class="ti ti-bell"></i> My Guests
            </a>
        @endif
        <a href="{{ route('clients.index', ['filter'=>'today']) }}"
           class="nav-item {{ request()->get('filter')==='today' ? 'active' : '' }}">
            <i class="ti ti-calendar-today"></i> Today's Guests
        </a>
        <a href="{{ route('clients.index', ['filter'=>'month']) }}"
           class="nav-item {{ request()->get('filter')==='month' ? 'active' : '' }}">
            <i class="ti ti-calendar-month"></i> This Month
        </a>
        @if(auth()->user()->isAdmin())
            <a href="{{ route('clients.export') }}" class="nav-item">
                <i class="ti ti-file-spreadsheet"></i> Export Excel
            </a>
            <a href="{{ route('clients.trash') }}" class="nav-item {{ request()->routeIs('clients.trash') ? 'active' : '' }}">
                <i class="ti ti-trash"></i> Recycle Bin
                @php $trashedCount = $nav["trashed"]; @endphp
                @if($trashedCount)
                    <span class="nav-badge">{{ $trashedCount }}</span>
                @endif
            </a>
            <div class="nav-label">Admin</div>
            <a href="{{ route('admin.users.index') }}"
               class="nav-item {{ request()->routeIs('admin.users.*') ? 'active' : '' }}">
                <i class="ti ti-users-group"></i> Manage Users
            </a>
            <a href="{{ route('admin.employees.index') }}"
               class="nav-item {{ request()->routeIs('admin.employees.*') ? 'active' : '' }}">
                <i class="ti ti-address-book"></i> Staff List
            </a>
            <a href="{{ route('admin.duplicates.index') }}"
               class="nav-item {{ request()->routeIs('admin.duplicates.*') ? 'active' : '' }}">
                <i class="ti ti-copy"></i> Duplicates
                @if($nav['duplicates'])
                    <span class="nav-badge">{{ $nav['duplicates'] }}</span>
                @endif
            </a>
        @endif
    </nav>
    <div class="sidebar-footer">
        <div class="user-row">
            <div class="user-av">{{ strtoupper(substr(auth()->user()->name, 0, 1)) }}</div>
            <div class="user-meta">
                <div class="user-name">{{ auth()->user()->name }}</div>
                <div class="user-role">{{ auth()->user()->isAdmin() ? 'Admin' : 'Staff' }}</div>
            </div>
            <a href="{{ route('profile.edit') }}" class="user-action" title="Profile">
                <i class="ti ti-user-circle"></i>
            </a>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="user-action" title="Sign out">
                    <i class="ti ti-logout"></i>
                </button>
            </form>
        </div>
    </div>
</aside>



<div class="main-wrap">
    <header class="topbar">
        <button class="menu-toggle"
                onclick="document.getElementById('sidebar').classList.toggle('open');document.getElementById('sidebarOverlay').classList.toggle('show');">
            <i class="ti ti-menu-2"></i>
        </button>
        <div class="topbar-title">
            @yield('topbar-title', 'Dashboard')
            <span class="topbar-sub"> · @yield('topbar-sub')</span>
        </div>
        <div class="topbar-actions">
            <div class="notif-bell-wrap">
                <button class="notif-bell-btn" onclick="toggleNotifDropdown()" id="notifBellBtn">
                    <i class="ti ti-bell"></i>
                    <span class="notif-badge" id="notifBadge" style="display:none;">0</span>
                </button>
                <div class="notif-dropdown" id="notifDropdown">
                    <div class="notif-dropdown-header">
                        <span>Notifications</span>
                        <button onclick="markAllNotifRead()" class="notif-mark-all">Mark all read</button>
                    </div>
                    <div class="notif-list" id="notifList">
                        <div class="notif-empty">Loading...</div>
                    </div>
                </div>
            </div>
            @yield('topbar-actions')
        </div>
    </header>

    <main class="page-body">

        {{-- Flash messages --}}
        @if(session('success') || session('info') || session('error'))
            <div id="toast" class="toast-stack">
                @if(session('success'))
                    <div class="toast-msg toast-success">
                        <i class="ti ti-circle-check"></i> {{ session('success') }}
                    </div>
                @endif
                @if(session('info'))
                    <div class="toast-msg toast-info">
                        <i class="ti ti-info-circle"></i> {{ session('info') }}
                    </div>
                @endif
                @if(session('error'))
                    <div class="toast-msg toast-error">
                        <i class="ti ti-alert-circle"></i> {{ session('error') }}
                    </div>
                @endif
            </div>
            <script>
                setTimeout(() => {
                    document.querySelectorAll('.toast-msg').forEach(t => {
                        t.style.transition='opacity 400ms,transform 400ms';
                        t.style.opacity='0';t.style.transform='translateX(20px)';
                        setTimeout(()=>t.remove(),400);
                    });
                },3500);
            </script>
        @endif

        @yield('content')
    </main>
</div>

{{-- Swipe right to go back --}}
<script>
    let touchStartX=0,touchStartY=0;
    document.addEventListener('touchstart',e=>{touchStartX=e.touches[0].clientX;touchStartY=e.touches[0].clientY;},{passive:true});
    document.addEventListener('touchend',e=>{
        const dx=e.changedTouches[0].clientX-touchStartX;
        const dy=Math.abs(e.changedTouches[0].clientY-touchStartY);
        if(dx>80&&dy<40&&touchStartX<40) history.back();
    });
</script>

{{-- Delete Confirm Modal --}}
<div id="deleteModal" class="modal">
    <div class="modal-backdrop" onclick="closeModal('deleteModal')"></div>
    <div class="modal-panel is-narrow">
        <div class="modal-mark"><i class="ti ti-trash"></i></div>
        <div class="modal-title">Delete Record?</div>
        <div id="deleteModalName" class="modal-sub"></div>
        <div class="modal-actions">
            <button type="button" class="btn btn-secondary btn-lg" onclick="closeModal('deleteModal')">Cancel</button>
            <form id="deleteModalForm" method="POST">
                @csrf @method('DELETE')
                <button type="submit" class="btn btn-danger-solid btn-lg">Delete</button>
            </form>
        </div>
    </div>
</div>

<script>
    // Every modal in the app opens and closes through these two, so the
    // open/closed state lives in one class rather than in inline styles.
    function openModal(id){document.getElementById(id)?.classList.add('is-open');}
    function closeModal(id){document.getElementById(id)?.classList.remove('is-open');}

    function confirmDelete(url,name){
        document.getElementById('deleteModalName').textContent='This will permanently delete "'+name+'".';
        document.getElementById('deleteModalForm').action=url;
        openModal('deleteModal');
    }
    document.addEventListener('keydown',e=>{
        if(e.key==='Escape') document.querySelectorAll('.modal.is-open').forEach(m=>m.classList.remove('is-open'));
    });
</script>

{{-- Session timeout warning --}}
<script>
    const SESSION_MINUTES={{ config('session.lifetime') }};
    setTimeout(()=>{
        const t=document.createElement('div');
        t.className='toast-center';
        t.innerHTML=`<div class="toast-msg toast-warning"><i class="ti ti-clock-exclamation"></i><div><div class="toast-title">Session expiring soon</div><div class="toast-detail">Your session will expire in 2 minutes.</div></div><button class="toast-dismiss" onclick="this.closest('.toast-center').remove()">Dismiss</button></div>`;
        document.body.appendChild(t);
    },(SESSION_MINUTES*60*1000)-(2*60*1000));
</script>

<script>
    // ═══════════════ Notification Bell Dropdown ═══════════════
    function toggleNotifDropdown() {
        const dd = document.getElementById('notifDropdown');
        dd.classList.toggle('open');
        if (dd.classList.contains('open')) loadNotifications();
    }

    document.addEventListener('click', function(e) {
        const wrap = document.querySelector('.notif-bell-wrap');
        if (wrap && !wrap.contains(e.target)) {
            document.getElementById('notifDropdown')?.classList.remove('open');
        }
    });

    async function loadNotifications() {
        try {
            const res = await fetch('{{ route("notifications.index") }}');
            const data = await res.json();
            renderNotifications(data.notifications);
            updateBadge(data.unread_count);
        } catch (e) { console.error('Failed to load notifications', e); }
    }

    function renderNotifications(items) {
        const list = document.getElementById('notifList');
        if (!items.length) {
            list.innerHTML = '<div class="notif-empty"><i class="ti ti-bell-off"></i>No notifications</div>';
            return;
        }
        list.innerHTML = items.map(n => `
        <a href="${n.url}" class="notif-item ${n.read ? '' : 'unread'}" onclick="markNotifRead('${n.id}')">
            <div class="notif-icon ${n.urgency || 'today'}">
                <i class="ti ti-calendar-due"></i>
            </div>
            <div class="notif-text">
                <div class="notif-msg">${n.message}</div>
                <div class="notif-time">${n.created_at}</div>
            </div>
        </a>
    `).join('');
    }

    function updateBadge(count) {
        const badge = document.getElementById('notifBadge');
        if (count > 0) {
            badge.textContent = count > 9 ? '9+' : count;
            badge.style.display = 'flex';
        } else {
            badge.style.display = 'none';
        }
    }

    async function markNotifRead(id) {
        await fetch(`/notifications/${id}/read`, {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content }
        });
    }

    async function markAllNotifRead() {
        await fetch('{{ route("notifications.readAll") }}', {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content }
        });
        loadNotifications();
    }

    // Poll every 60 seconds for new notifications
    loadNotifications();
    setInterval(loadNotifications, 60000);

    // ═══════════════ Browser Push Subscription ═══════════════
    async function setupPushNotifications() {
        if (!('serviceWorker' in navigator) || !('PushManager' in window)) {
            console.log('Push notifications not supported in this browser.');
            return;
        }

        try {
            // Ask the server for the key *before* prompting. Without VAPID
            // configured the subscription cannot succeed, and asking for a
            // notification permission we then cannot use just trains people
            // to hit Block.
            const keyRes = await fetch('{{ route("push.vapidKey") }}');
            const { publicKey } = await keyRes.json();

            if (!publicKey) {
                console.log('Push not configured on the server; skipping.');
                return;
            }

            const registration = await navigator.serviceWorker.register('/sw.js');

            const permission = await Notification.requestPermission();
            if (permission !== 'granted') {
                console.log('Push permission denied.');
                return;
            }

            const subscription = await registration.pushManager.subscribe({
                userVisibleOnly: true,
                applicationServerKey: urlBase64ToUint8Array(publicKey),
            });

            await fetch('{{ route("push.subscribe") }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                },
                body: JSON.stringify(subscription.toJSON()),
            });

            console.log('Push notifications enabled.');
        } catch (err) {
            console.error('Push setup failed:', err);
        }
    }

    function urlBase64ToUint8Array(base64String) {
        const padding = '='.repeat((4 - base64String.length % 4) % 4);
        const base64 = (base64String + padding).replace(/-/g, '+').replace(/_/g, '/');
        const rawData = window.atob(base64);
        const outputArray = new Uint8Array(rawData.length);
        for (let i = 0; i < rawData.length; ++i) {
            outputArray[i] = rawData.charCodeAt(i);
        }
        return outputArray;
    }

    // Ask for push permission once, after a short delay (better UX than asking immediately on load)
    setTimeout(() => {
        if (Notification.permission === 'default') {
            setupPushNotifications();
        }
    }, 3000);
</script>

@stack('scripts')
</body>
</html>
