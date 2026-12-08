@extends('layouts.app')

@section('title', 'Recycle Bin')
@section('topbar-title', 'Recycle Bin')
@section('topbar-sub', $clients->total() . ' deleted guests')

@section('topbar-actions')
    <a href="{{ route('clients.index') }}" class="btn btn-secondary btn-sm">
        <i class="ti ti-arrow-left"></i> <span class="btn-text">Back to Guests</span>
    </a>
@endsection

@section('content')

    <div class="filter-bar">
    <form method="GET" action="{{ route('clients.trash') }}" class="search-wrap">
        <i class="ti ti-search"></i>
        <input type="text" name="search" value="{{ request('search') }}" placeholder="Search deleted guests…" autocomplete="off"/>
    </form>
    </div>

    <div class="card">
        <div class="table-scroll">
            <table class="data-table">
                <thead>
                <tr>
                    <th>#</th>
                    <th>Client / Company</th>
                    <th>Phone</th>
                    <th>Deleted On</th>
                    <th class="th-actions-wide">Actions</th>
                </tr>
                </thead>
                <tbody>
                @forelse($clients as $i => $c)
                    <tr>
                        <td class="col-mono">{{ $clients->firstItem() + $i }}</td>
                        <td>
                            <div class="col-name">{{ $c->name }}</div>
                            @if($c->organization)
                                <div class="list-row-meta">{{ $c->organization }}</div>
                            @endif
                        </td>
                        <td class="col-mono">{{ $c->phone ?: '—' }}</td>
                        <td class="col-mono">{{ $c->deleted_at->format('d M Y, h:i A') }}</td>
                        <td class="col-actions">
                            <div class="action-group">
                                <form method="POST" action="{{ route('clients.restore', $c->id) }}">
                                    @csrf @method('PATCH')
                                    <button type="submit" class="btn btn-secondary btn-sm">
                                        <i class="ti ti-arrow-back-up"></i> Restore
                                    </button>
                                </form>
                                <button type="button" class="btn btn-danger btn-sm"
                                        onclick="confirmForceDelete('{{ route('clients.forceDelete', $c->id) }}', '{{ addslashes($c->name) }}')">
                                    <i class="ti ti-trash-x"></i> Delete Forever
                                </button>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5">
                            <div class="empty-state">
                                <i class="ti ti-trash-off"></i>
                                <h3>Recycle Bin is empty</h3>
                                <p>Deleted guests will show up here and can be restored.</p>
                            </div>
                        </td></tr>
                @endforelse
                </tbody>
            </table>
        </div>

        @if($clients->hasPages())
            <div class="pagination-bar">{{ $clients->links() }}</div>
        @endif
    </div>

    {{-- Permanent delete confirmation --}}
    <div id="forceDeleteModal" class="modal">
        <div class="modal-backdrop" onclick="closeModal('forceDeleteModal')"></div>
        <div class="modal-panel is-narrow">
            <div class="modal-mark"><i class="ti ti-alert-triangle"></i></div>
            <div class="modal-title">Permanently Delete?</div>
            <div id="forceDeleteModalName" class="modal-sub"></div>
            <div class="modal-warn">This cannot be undone — the record will be gone for good.</div>
            <div class="modal-actions">
                <button type="button" class="btn btn-secondary btn-lg" onclick="closeModal('forceDeleteModal')">Cancel</button>
                <form id="forceDeleteModalForm" method="POST">
                    @csrf @method('DELETE')
                    <button type="submit" class="btn btn-danger-solid btn-lg">Delete Forever</button>
                </form>
            </div>
        </div>
    </div>

    <script>
        function confirmForceDelete(url, name) {
            document.getElementById('forceDeleteModalName').textContent = 'This will permanently delete "' + name + '".';
            document.getElementById('forceDeleteModalForm').action = url;
            openModal('forceDeleteModal');
        }
    </script>

@endsection
