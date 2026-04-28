@extends('admin.layout')

@section('content')
<div x-data="dashboard()">

    {{-- Stats bar --}}
    <div class="grid grid-cols-3 gap-4 mb-6">
        <div class="bg-white rounded-lg p-4 shadow-sm">
            <div class="text-xs text-slate-500 uppercase tracking-wide">Total Tenants</div>
            <div class="text-2xl font-bold text-slate-900 mt-1"
                 x-text="stats ? stats.total_tenants : '—'"></div>
        </div>
        <div class="bg-white rounded-lg p-4 shadow-sm">
            <div class="text-xs text-slate-500 uppercase tracking-wide">New This Month</div>
            <div class="text-2xl font-bold text-slate-900 mt-1"
                 x-text="stats ? stats.new_this_month : '—'"></div>
        </div>
        <div class="bg-white rounded-lg p-4 shadow-sm">
            <div class="text-xs text-slate-500 uppercase tracking-wide">Active DBs</div>
            <div class="text-2xl font-bold text-slate-900 mt-1"
                 x-text="tenants.filter(t => t.db_ok).length"></div>
        </div>
    </div>

    {{-- Tenants table --}}
    <div x-show="initError"
         class="bg-red-50 border border-red-200 text-red-700 text-sm px-4 py-3 rounded mb-4"
         x-text="initError"></div>
    <div class="bg-white rounded-lg shadow-sm overflow-hidden">
        <div class="px-4 py-3 border-b border-slate-100 flex justify-between items-center">
            <span class="text-sm font-semibold text-slate-900">Tenants</span>
            <button @click="showAddModal = true"
                class="bg-blue-600 hover:bg-blue-700 text-white text-xs px-3 py-1.5
                       rounded transition-colors">
                + Add Tenant
            </button>
        </div>

        <div x-show="loading" class="px-4 py-8 text-center text-sm text-slate-400">
            Loading…
        </div>

        <template x-if="!loading">
            <div>
                <template x-if="tenants.length === 0">
                    <div class="px-4 py-8 text-center text-sm text-slate-400">
                        No tenants yet.
                    </div>
                </template>

                <template x-for="tenant in tenants" :key="tenant.id">
                    <div>
                        <div class="px-4 py-3 border-b border-slate-50 flex items-center gap-4 text-sm">
                            <span class="font-semibold text-slate-900 w-32 truncate"
                                  x-text="tenant.name"></span>
                            <span class="text-slate-500 flex-1 truncate"
                                  x-text="tenant.domain || '—'"></span>
                            <span class="text-xs w-16 shrink-0"
                                  :class="tenant.db_ok ? 'text-green-600' : 'text-red-500'"
                                  x-text="tenant.db_ok ? '● DB OK' : '● DB Error'"></span>
                            <button @click="loadStats(tenant)"
                                class="text-slate-400 hover:text-slate-600 text-xs shrink-0"
                                x-text="tenant._open ? '▲' : '▼'"></button>
                            <button @click="copyToken(tenant)"
                                class="text-blue-600 hover:text-blue-800 text-xs shrink-0 w-12 text-right"
                                x-text="copiedToken === tenant.id ? 'Copied!' : 'Token'"></button>
                            <template x-if="deleteConfirm === tenant.id">
                                <span class="text-xs flex gap-2 shrink-0">
                                    <span class="text-slate-600">Delete?</span>
                                    <button @click="deleteTenant(tenant.id)"
                                        class="text-red-600 font-medium">Yes</button>
                                    <button @click="deleteConfirm = null"
                                        class="text-slate-500">No</button>
                                </span>
                            </template>
                            <template x-if="deleteConfirm !== tenant.id">
                                <button @click="deleteConfirm = tenant.id"
                                    class="text-red-500 hover:text-red-700 text-xs shrink-0">
                                    Delete
                                </button>
                            </template>
                        </div>
                        <div x-show="tenant._open"
                             class="px-4 py-2 bg-slate-50 border-b border-slate-100
                                    text-xs text-slate-600 flex gap-6">
                            <span>Users: <strong x-text="tenant._stats ? tenant._stats.users : '…'"></strong></span>
                            <span>Orders: <strong x-text="tenant._stats ? tenant._stats.orders : '…'"></strong></span>
                            <span>Shifts: <strong x-text="tenant._stats ? tenant._stats.shifts : '…'"></strong></span>
                        </div>
                    </div>
                </template>
            </div>
        </template>
    </div>

    {{-- Add Tenant Modal --}}
    <div x-show="showAddModal"
         class="fixed inset-0 bg-black/40 flex items-center justify-center z-50"
         @keydown.escape.window="showAddModal = false; addError = null; newTenant = { name: '', domain: '' }">
        <div class="bg-white rounded-lg shadow-xl p-6 w-full max-w-md" @click.stop>
            <h2 class="text-base font-semibold text-slate-900 mb-4">Add Tenant</h2>

            <div x-show="addError"
                 class="bg-red-50 border border-red-200 text-red-700 text-xs px-3 py-2 rounded mb-3"
                 x-text="addError"></div>

            <div class="mb-3">
                <label class="block text-xs font-medium text-slate-700 mb-1">Name</label>
                <input type="text" x-model="newTenant.name"
                    class="w-full border border-slate-300 rounded px-3 py-2 text-sm
                           focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>
            <div class="mb-4">
                <label class="block text-xs font-medium text-slate-700 mb-1">Domain</label>
                <input type="text" x-model="newTenant.domain" placeholder="acme.localhost"
                    class="w-full border border-slate-300 rounded px-3 py-2 text-sm
                           focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>
            <div class="flex justify-end gap-2">
                <button @click="showAddModal = false; addError = null"
                    class="px-4 py-2 text-sm text-slate-600 hover:text-slate-900">
                    Cancel
                </button>
                <button @click="addTenant()"
                    class="bg-blue-600 hover:bg-blue-700 text-white text-sm
                           px-4 py-2 rounded transition-colors">
                    Create
                </button>
            </div>
        </div>
    </div>

</div>

<script>
function dashboard() {
    return {
        stats:         null,
        tenants:       [],
        loading:       true,
        initError:     null,
        showAddModal:  false,
        newTenant:     { name: '', domain: '' },
        addError:      null,
        deleteConfirm: null,
        copiedToken:   null,

        csrfToken() {
            return document.querySelector('meta[name=csrf-token]').content;
        },

        async init() {
            try {
                const [statsRes, tenantsRes] = await Promise.all([
                    fetch('/admin/api/stats'),
                    fetch('/admin/api/tenants'),
                ]);
                this.stats   = await statsRes.json();
                this.tenants = (await tenantsRes.json()).map(t => ({ ...t, _open: false, _stats: null }));
            } catch (e) {
                this.initError = 'Failed to load dashboard data. Please refresh the page.';
            } finally {
                this.loading = false;
            }
        },

        async refresh() {
            const [statsRes, tenantsRes] = await Promise.all([
                fetch('/admin/api/stats'),
                fetch('/admin/api/tenants'),
            ]);
            this.stats   = await statsRes.json();
            this.tenants = (await tenantsRes.json()).map(t => ({ ...t, _open: false, _stats: null }));
        },

        async addTenant() {
            this.addError = null;
            const res = await fetch('/admin/api/tenants', {
                method:  'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': this.csrfToken(),
                },
                body: JSON.stringify(this.newTenant),
            });
            if (!res.ok) {
                const data    = await res.json();
                this.addError = data.errors
                    ? Object.values(data.errors).flat().join(' ')
                    : (data.message || 'An error occurred.');
                return;
            }
            this.showAddModal = false;
            this.newTenant    = { name: '', domain: '' };
            await this.refresh();
        },

        async deleteTenant(id) {
            this.deleteConfirm = null;
            try {
                const res = await fetch('/admin/api/tenants/' + id, {
                    method:  'DELETE',
                    headers: { 'X-CSRF-TOKEN': this.csrfToken() },
                });
                if (!res.ok) {
                    alert('Failed to delete tenant.');
                    return;
                }
                await this.refresh();
            } catch (e) {
                alert('Network error while deleting tenant.');
            }
        },

        async copyToken(tenant) {
            const res = await fetch('/admin/api/tenants/' + tenant.id + '/token', {
                method:  'POST',
                headers: { 'X-CSRF-TOKEN': this.csrfToken() },
            });
            if (!res.ok) {
                alert('No admin user found in this tenant.');
                return;
            }
            const data = await res.json();
            try {
                await navigator.clipboard.writeText(data.token);
                this.copiedToken = tenant.id;
                setTimeout(() => { this.copiedToken = null; }, 2000);
            } catch (e) {
                alert('Could not copy token to clipboard. Token: ' + data.token);
            }
        },

        async loadStats(tenant) {
            tenant._open = !tenant._open;
            if (tenant._open && !tenant._stats) {
                try {
                    const res     = await fetch('/admin/api/tenants/' + tenant.id + '/stats');
                    tenant._stats = await res.json();
                } catch (e) {
                    tenant._open = false;
                }
            }
        },
    };
}
</script>
@endsection
