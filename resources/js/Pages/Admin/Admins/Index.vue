<script setup>
import { Link, usePage } from '@inertiajs/vue3'
import AdminLayout from '../../AdminLayout.vue'

defineOptions({ layout: AdminLayout })

const props = defineProps({
  admins: { type: Object, required: true },
  currentAdminId: { type: Number, required: true },
  adminCount: { type: Number, required: true },
  adminManagementUrls: { type: Object, required: true },
})
const page = usePage()
const csrf = page.props.adminLayout.csrfToken
const editUrl = (id) => `${props.adminManagementUrls.updateBase}/${id}`
const deleteUrl = (id) => `${props.adminManagementUrls.updateBase}/${id}`
</script>

<template>
  <div class="alert alert-subtle-warning fs-9 py-2" role="status">
    Every account here has full Super Admin access to the whole panel. There are {{ adminCount }} account(s).
  </div>

  <div class="card mb-4 border-primary">
    <div class="card-body">
      <h5 class="mb-3">Add a Super Admin</h5>
      <form method="POST" :action="adminManagementUrls.store">
        <input type="hidden" name="_token" :value="csrf">
        <div class="row g-3 align-items-end">
          <div class="col-md-3"><label class="form-label" for="new-admin-name">Name</label><input id="new-admin-name" class="form-control" name="name" maxlength="100" autocomplete="name" required></div>
          <div class="col-md-3"><label class="form-label" for="new-admin-email">Email</label><input id="new-admin-email" class="form-control" type="email" name="email" maxlength="150" autocomplete="email" required></div>
          <div class="col-md-2"><label class="form-label" for="new-admin-password">Password</label><input id="new-admin-password" class="form-control" type="password" name="password" minlength="8" autocomplete="new-password" required></div>
          <div class="col-md-2"><label class="form-label" for="new-admin-password-confirmation">Confirm password</label><input id="new-admin-password-confirmation" class="form-control" type="password" name="password_confirmation" minlength="8" autocomplete="new-password" required></div>
          <div class="col-md-2"><button class="btn btn-primary w-100" type="submit">Add account</button></div>
        </div>
      </form>
    </div>
  </div>

  <div class="card">
    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0">
        <thead><tr><th class="ps-3">Account</th><th>Created</th><th>Update account</th><th class="text-end pe-3">Action</th></tr></thead>
        <tbody>
          <tr v-for="admin in admins.data" :key="admin.id">
            <td class="ps-3"><div class="fw-semibold">{{ admin.name }} <span v-if="admin.id === currentAdminId" class="badge badge-phoenix badge-phoenix-primary ms-1">You</span></div><div class="text-body-tertiary">{{ admin.email }}</div></td>
            <td>{{ admin.created_at || '—' }}</td>
            <td>
              <form class="row g-2" method="POST" :action="editUrl(admin.id)">
                <input type="hidden" name="_token" :value="csrf"><input type="hidden" name="_method" value="PUT">
                <div class="col-lg-5"><label class="visually-hidden" :for="`admin-name-${admin.id}`">Name</label><input :id="`admin-name-${admin.id}`" class="form-control form-control-sm" name="name" :value="admin.name" maxlength="100" required></div>
                <div class="col-lg-7"><label class="visually-hidden" :for="`admin-email-${admin.id}`">Email</label><input :id="`admin-email-${admin.id}`" class="form-control form-control-sm" type="email" name="email" :value="admin.email" maxlength="150" required></div>
                <div class="col-lg-5"><label class="visually-hidden" :for="`admin-password-${admin.id}`">New password (optional)</label><input :id="`admin-password-${admin.id}`" class="form-control form-control-sm" type="password" name="password" minlength="8" autocomplete="new-password" placeholder="New password (optional)"></div>
                <div class="col-lg-5"><label class="visually-hidden" :for="`admin-password-confirmation-${admin.id}`">Confirm new password</label><input :id="`admin-password-confirmation-${admin.id}`" class="form-control form-control-sm" type="password" name="password_confirmation" minlength="8" autocomplete="new-password" placeholder="Confirm new password"></div>
                <div class="col-lg-2"><button class="btn btn-sm btn-phoenix-primary w-100" type="submit">Save</button></div>
              </form>
            </td>
            <td class="text-end pe-3">
              <form v-if="admin.id !== currentAdminId && adminCount > 1" method="POST" :action="deleteUrl(admin.id)">
                <input type="hidden" name="_token" :value="csrf"><input type="hidden" name="_method" value="DELETE">
                <button class="btn btn-sm btn-phoenix-danger" type="submit" data-confirm="This Super Admin will lose access to the panel." data-confirm-title="Delete Super Admin?">Delete</button>
              </form>
              <span v-else class="text-body-tertiary small">{{ admin.id === currentAdminId ? 'Cannot delete yourself' : 'Last account' }}</span>
            </td>
          </tr>
          <tr v-if="admins.data.length === 0"><td colspan="4" class="text-center text-body-tertiary py-5">No Super Admin accounts found.</td></tr>
        </tbody>
      </table>
    </div>
    <nav v-if="admins.last_page > 1" class="p-3" aria-label="Super Admin pages"><ul class="pagination mb-0">
      <li v-for="(link, index) in admins.links" :key="index" class="page-item" :class="{ active: link.active, disabled: !link.url }"><Link class="page-link" :href="link.url || '#'" preserve-scroll><span v-html="link.label"></span></Link></li>
    </ul></nav>
  </div>
</template>
