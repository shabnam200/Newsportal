<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3'

const props = defineProps({
  roleKey: { type: String, required: true },
  roleLabel: { type: String, required: true },
  rolePlural: { type: String, required: true },
  canGrantPublish: { type: Boolean, default: true },
  users: { type: Array, required: true },
  setup: { type: Object, required: true },
  limits: { type: Object, required: true },
  storeUrl: { type: String, required: true },
  updateUrl: { type: String, required: true },
})

const page = usePage()
const editingId = ref(null)
const formOpen = ref(false)
const search = ref('')
const form = useForm(blankForm())

function blankForm() {
  return {
    name: '',
    can_auto_publish: false,
    password: '',
    password_confirmation: '',
    emails: [''],
    phones: [''],
    description: '',
    image: null,
    clear_image: false,
    meta_title: '',
    meta_description: '',
    meta_keywords: '',
    meta_image: null,
    clear_meta_image: false,
  }
}

const editingUser = computed(() => props.users.find((user) => Number(user.id) === Number(editingId.value)) || null)
const filteredUsers = computed(() => {
  const query = search.value.trim().toLocaleLowerCase()
  if (!query) return props.users
  return props.users.filter((user) => [user.name, ...user.emails, ...user.phones].some((value) => String(value).toLocaleLowerCase().includes(query)))
})
const canSave = computed(() => props.setup.tenantReady && props.setup.mainReady)

onMounted(() => {
  const root = document.getElementById('portal-inertia')
  const content = document.querySelector('#app .content')
  if (root && content && root.parentElement !== content) content.appendChild(root)
})

// Moving to another sub-module (Editor -> Reporter ...) re-uses this page: start from a clean form for that role.
watch(() => props.roleKey, () => {
  resetForm()
  search.value = ''
})

function resetForm() {
  formOpen.value = false
  editingId.value = null
  form.defaults(blankForm())
  form.reset()
  form.clearErrors()
}

function editUser(user) {
  formOpen.value = true
  editingId.value = user.id
  form.defaults({
    ...blankForm(),
    name: user.name,
    can_auto_publish: Boolean(user.can_auto_publish),
    emails: user.emails.length ? [...user.emails] : [''],
    phones: user.phones.length ? [...user.phones] : [''],
    description: user.description || '',
    meta_title: user.meta_title || '',
    meta_description: user.meta_description || '',
    meta_keywords: user.meta_keywords || '',
  })
  form.reset()
  form.clearErrors()
}

function openCreateForm() {
  resetForm()
  formOpen.value = true
}

function addRow(field, max) {
  if (form[field].length < max) form[field].push('')
}

function removeRow(field, index) {
  form[field].splice(index, 1)
  if (!form[field].length) form[field].push('')
}

function submit() {
  const options = { forceFormData: true, preserveScroll: true, onSuccess: resetForm }
  if (editingId.value) {
    form.transform((data) => ({ ...data, _method: 'put' })).post(`${props.updateUrl}/${editingId.value}`, options)
  } else {
    form.transform((data) => data).post(props.storeUrl, options)
  }
}

function toggleUser(user) {
  router.post(`${props.updateUrl}/${user.id}/toggle`, {}, { preserveScroll: true })
}

function initials(name) {
  return String(name || '?').trim().split(/\s+/).slice(0, 2).map((part) => part[0]).join('').toUpperCase()
}
</script>

<template>
  <Head :title="`User Management - ${rolePlural}`" />
  <div class="user-management-page">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
      <div>
        <h2 class="mb-1 text-body-emphasis">{{ rolePlural }}</h2>
        <p class="mb-0 text-body-tertiary">User Management &middot; add and manage the portal's {{ rolePlural.toLocaleLowerCase() }}.</p>
      </div>
      <span class="badge badge-phoenix badge-phoenix-secondary">{{ users.length }} {{ users.length === 1 ? roleLabel.toLocaleLowerCase() : rolePlural.toLocaleLowerCase() }}</span>
    </div>

    <div v-if="!setup.tenantReady" class="alert alert-subtle-warning" role="alert">
      This portal's database has not been updated for User Management yet. Run <code>php artisan tenants:migrate</code>, then reload this page.
    </div>
    <div v-if="!setup.mainReady" class="alert alert-subtle-warning" role="alert">
      The main users table is not ready. Import <code>database/main/2026_11_30_000001_link_users_to_portals.sql</code> first.
    </div>
    <div v-else-if="setup.tenantReady && !setup.mainProfileReady" class="alert alert-subtle-info" role="status">
      Users are saved, but the main users table does not have the new profile columns yet. Import
      <code>database/main/2026_12_09_000001_add_user_profile_fields.sql</code> to copy the full profile there too.
    </div>
    <div v-if="page.props.flash?.success" class="alert alert-subtle-success" role="status">{{ page.props.flash.success }}</div>
    <div v-if="page.props.flash?.error" class="alert alert-subtle-danger" role="alert">{{ page.props.flash.error }}</div>

    <div v-if="formOpen" class="um-modal-backdrop" @click.self="resetForm" @keydown.esc="resetForm">
    <div class="card mb-4 um-modal" role="dialog" aria-modal="true" :aria-label="editingId ? `Edit ${roleLabel.toLocaleLowerCase()}` : `Add ${roleLabel.toLocaleLowerCase()}`">
      <div class="card-header">
        <h4 class="card-title mb-0">{{ editingId ? `Edit ${editingUser?.role?.toLocaleLowerCase() || roleLabel.toLocaleLowerCase()}` : `Add ${roleLabel.toLocaleLowerCase()}` }}</h4>
        <button class="btn-close" type="button" aria-label="Close" @click="resetForm"></button>
      </div>
      <form class="um-modal-form" @submit.prevent="submit">
      <div class="card-body um-modal-body">
        <div class="row g-3">
          <div class="col-md-8">
            <label class="form-label" for="um-name">Name <span class="text-danger">*</span></label>
            <input id="um-name" v-model="form.name" class="form-control" maxlength="150" required>
            <div v-if="form.errors.name" class="invalid-feedback d-block">{{ form.errors.name }}</div>
          </div>
          <div class="col-md-6">
            <label class="form-label" for="um-password">{{ editingId ? 'Set new password' : 'Temporary password' }} <span v-if="!editingId" class="text-danger">*</span></label>
            <input id="um-password" v-model="form.password" class="form-control" type="password" minlength="6" maxlength="100" :required="!editingId" autocomplete="new-password">
            <div class="form-text">{{ editingId ? 'Leave blank to keep the current password.' : 'At least 6 characters. Give this temporary login password to the user; they can keep it or change it later from their edit form.' }}</div>
            <div v-if="form.errors.password" class="invalid-feedback d-block">{{ form.errors.password }}</div>
          </div>
          <div class="col-md-6">
            <label class="form-label" for="um-password-confirmation">Confirm password <span v-if="form.password" class="text-danger">*</span></label>
            <input id="um-password-confirmation" v-model="form.password_confirmation" class="form-control" type="password" minlength="6" maxlength="100" :required="Boolean(form.password)" autocomplete="new-password">
            <div v-if="form.errors.password_confirmation" class="invalid-feedback d-block">{{ form.errors.password_confirmation }}</div>
          </div>
          <div class="col-md-6">
            <label class="form-label">Phone numbers <span class="text-danger">*</span></label>
            <div v-for="(phone, index) in form.phones" :key="`phone-${index}`" class="mb-2">
              <div class="input-group">
                <input v-model="form.phones[index]" class="form-control" type="tel" inputmode="tel" maxlength="20" placeholder="017XXXXXXXX" :aria-label="`Phone ${index + 1}`">
                <span v-if="index === 0" class="input-group-text fs-10">Primary</span>
                <button v-if="form.phones.length > 1" class="btn btn-phoenix-secondary" type="button" :aria-label="`Remove phone ${index + 1}`" @click="removeRow('phones', index)"><span class="fas fa-times" aria-hidden="true"></span></button>
              </div>
              <div v-if="form.errors[`phones.${index}`]" class="invalid-feedback d-block">{{ form.errors[`phones.${index}`] }}</div>
            </div>
            <div v-if="form.errors.phones" class="invalid-feedback d-block mb-2">{{ form.errors.phones }}</div>
            <button v-if="form.phones.length < limits.phones" class="btn btn-link btn-sm px-0" type="button" @click="addRow('phones', limits.phones)">+ Add another phone</button>
            <div class="form-text">The primary phone is the mobile number of this account and cannot be used by any other account.</div>
          </div>
          <div class="col-md-6">
            <label class="form-label">Email addresses</label>
            <div v-for="(email, index) in form.emails" :key="`email-${index}`" class="mb-2">
              <div class="input-group">
                <input v-model="form.emails[index]" class="form-control" type="email" maxlength="100" placeholder="name@example.com" :aria-label="`Email ${index + 1}`">
                <span v-if="index === 0" class="input-group-text fs-10">Primary</span>
                <button v-if="form.emails.length > 1 || form.emails[0]" class="btn btn-phoenix-secondary" type="button" :aria-label="`Remove email ${index + 1}`" @click="removeRow('emails', index)"><span class="fas fa-times" aria-hidden="true"></span></button>
              </div>
              <div v-if="form.errors[`emails.${index}`]" class="invalid-feedback d-block">{{ form.errors[`emails.${index}`] }}</div>
            </div>
            <div v-if="form.errors.emails" class="invalid-feedback d-block mb-2">{{ form.errors.emails }}</div>
            <button v-if="form.emails.length < limits.emails" class="btn btn-link btn-sm px-0" type="button" @click="addRow('emails', limits.emails)">+ Add another email</button>
          </div>

          <div class="col-md-6">
            <label class="form-label" for="um-description">Description</label>
            <textarea id="um-description" v-model="form.description" class="form-control" maxlength="5000" rows="4" placeholder="Short bio / about this person"></textarea>
            <div v-if="form.errors.description" class="invalid-feedback d-block">{{ form.errors.description }}</div>
          </div>
          <div class="col-md-6">
            <label class="form-label" for="um-image">Image</label>
            <input id="um-image" class="form-control" type="file" accept="image/jpeg,image/png,image/webp,image/gif,image/bmp" @input="form.image = $event.target.files[0] || null; form.clear_image = false">
            <img v-if="editingUser?.image_url && !form.clear_image && !form.image" class="um-preview mt-2" :src="editingUser.image_url" alt="Current profile image">
            <div v-if="form.image" class="form-text">Selected: {{ form.image.name }}</div>
            <div v-if="editingUser?.image_url && !form.image" class="form-check mt-2">
              <input id="um-clear-image" v-model="form.clear_image" class="form-check-input" type="checkbox">
              <label class="form-check-label" for="um-clear-image">Remove current image</label>
            </div>
            <div v-if="form.errors.image" class="invalid-feedback d-block">{{ form.errors.image }}</div>
          </div>

          <div class="col-12"><hr class="my-1"><h5 class="mb-0 text-body-emphasis">SEO / Meta</h5></div>
          <div class="col-md-6">
            <label class="form-label" for="um-meta-title">Meta title</label>
            <input id="um-meta-title" v-model="form.meta_title" class="form-control" maxlength="255">
            <div v-if="form.errors.meta_title" class="invalid-feedback d-block">{{ form.errors.meta_title }}</div>
          </div>
          <div class="col-md-6">
            <label class="form-label" for="um-meta-keywords">Meta keywords</label>
            <input id="um-meta-keywords" v-model="form.meta_keywords" class="form-control" maxlength="500">
            <div v-if="form.errors.meta_keywords" class="invalid-feedback d-block">{{ form.errors.meta_keywords }}</div>
          </div>
          <div class="col-md-6">
            <label class="form-label" for="um-meta-description">Meta description</label>
            <textarea id="um-meta-description" v-model="form.meta_description" class="form-control" maxlength="500" rows="3"></textarea>
            <div v-if="form.errors.meta_description" class="invalid-feedback d-block">{{ form.errors.meta_description }}</div>
          </div>
          <div class="col-md-6">
            <label class="form-label" for="um-meta-image">Meta image</label>
            <input id="um-meta-image" class="form-control" type="file" accept="image/jpeg,image/png,image/webp,image/gif,image/bmp" @input="form.meta_image = $event.target.files[0] || null; form.clear_meta_image = false">
            <img v-if="editingUser?.meta_image_url && !form.clear_meta_image && !form.meta_image" class="um-preview mt-2" :src="editingUser.meta_image_url" alt="Current meta image">
            <div v-if="form.meta_image" class="form-text">Selected: {{ form.meta_image.name }}</div>
            <div v-if="editingUser?.meta_image_url && !form.meta_image" class="form-check mt-2">
              <input id="um-clear-meta-image" v-model="form.clear_meta_image" class="form-check-input" type="checkbox">
              <label class="form-check-label" for="um-clear-meta-image">Remove current meta image</label>
            </div>
            <div v-if="form.errors.meta_image" class="invalid-feedback d-block">{{ form.errors.meta_image }}</div>
            <div class="form-text">A blank title uses the person's name and Portal Info title. Blank description, keywords, and image use Portal Info defaults.</div>
          </div>
        </div>
      </div>
        <div class="um-modal-footer">
          <div v-if="canGrantPublish && ['desk-reporter', 'reporter', 'opinion-writer'].includes(roleKey)" class="um-publish-option">
            <div class="form-check">
              <input id="um-auto-publish" v-model="form.can_auto_publish" class="form-check-input" type="checkbox" :true-value="true" :false-value="false">
              <label class="form-check-label" for="um-auto-publish">Allow this user to publish news directly</label>
            </div>
            <div class="form-text">When off, their news is saved as a draft for an editor or owner to review.</div>
          </div>
          <div class="d-flex justify-content-end gap-2 ms-auto">
            <button class="btn btn-phoenix-secondary" type="button" @click="resetForm">Cancel</button>
            <button class="btn btn-primary" type="submit" :disabled="form.processing || !canSave">
              <span v-if="form.processing" class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span>
              {{ editingId ? 'Save changes' : `Add ${roleLabel.toLocaleLowerCase()}` }}
            </button>
          </div>
        </div>
      </form>
    </div>
    </div>

    <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-3">
      <div>
        <!-- <p class="mb-0 text-body-tertiary fs-9">Edit a profile or switch the account on or off.</p> -->
      </div>
      <div class="um-list-controls d-flex align-items-center gap-2 ms-auto">
      <div class="um-search search-box">
        <div class="position-relative">
          <input v-model="search" class="form-control search-input" type="search" :placeholder="`Search ${rolePlural.toLocaleLowerCase()}`" :aria-label="`Search ${rolePlural.toLocaleLowerCase()}`">
          <span class="fas fa-search search-box-icon" aria-hidden="true"></span>
        </div>
      </div>
      <button class="btn btn-primary um-add-button" type="button" @click="openCreateForm"><span class="fas fa-plus me-2" aria-hidden="true"></span>Add {{ roleLabel.toLocaleLowerCase() }}</button>
      </div>
    </div>

    <div class="mx-n4 px-4 mx-lg-n6 px-lg-6 bg-body-emphasis border-top border-bottom border-translucent position-relative top-1">
      <div class="table-responsive scrollbar mx-n1 px-1">
        <table class="table fs-9 mb-0 um-table">
          <thead>
            <tr>
              <th scope="col" class="ps-3">{{ roleLabel }}</th>
              <th scope="col">Contact</th>
              <th scope="col">Metadata</th>
              <th scope="col">Status</th>
              <th scope="col" class="text-end pe-3">Actions</th>
            </tr>
          </thead>
          <tbody>
            <tr v-if="!filteredUsers.length">
              <td colspan="5" class="text-center text-body-tertiary py-5">
                {{ users.length ? 'No one matches your search.' : `No ${rolePlural.toLocaleLowerCase()} yet. Add one above.` }}
              </td>
            </tr>
            <tr v-for="user in filteredUsers" :key="user.id">
              <td class="ps-3">
                <div class="d-flex align-items-center gap-2">
                  <img v-if="user.image_url" class="um-avatar" :src="user.image_url" :alt="user.name" loading="lazy">
                  <span v-else class="um-avatar um-avatar-fallback" aria-hidden="true">{{ initials(user.name) }}</span>
                  <div>
                    <div class="fw-semibold text-body-emphasis">{{ user.name }}</div>
                    <div v-if="user.description" class="um-desc text-body-tertiary">{{ user.description }}</div>
                  </div>
                </div>
              </td>
              <td class="text-body-tertiary text-break">
                <div v-for="phone in user.phones" :key="phone">{{ phone }}</div>
                <div v-for="email in user.emails" :key="email">{{ email }}</div>
              </td>
              <td>
                <span v-if="user.meta_image_url" class="badge badge-phoenix fs-10 badge-phoenix-success me-1">Image</span>
                <span v-if="user.meta_description" class="badge badge-phoenix fs-10 badge-phoenix-info me-1">Description</span>
                <span v-if="user.meta_keywords" class="badge badge-phoenix fs-10 badge-phoenix-secondary">Keywords</span>
                <span v-if="!user.meta_image_url && !user.meta_description && !user.meta_keywords" class="text-body-tertiary">Using defaults</span>
              </td>
              <td>
                <span class="badge badge-phoenix fs-10" :class="user.active ? 'badge-phoenix-success' : 'badge-phoenix-secondary'">{{ user.active ? 'Active' : 'Off' }}</span>
              </td>
              <td class="text-end pe-3">
                <div class="um-actions">
                  <button class="btn btn-phoenix-secondary" type="button" title="Edit" :aria-label="`Edit ${user.name}`" @click="editUser(user)"><span class="fas fa-pen" aria-hidden="true"></span></button>
                  <button class="btn btn-phoenix-secondary" type="button" :title="user.active ? 'Switch off' : 'Switch on'" :aria-label="`${user.active ? 'Switch off' : 'Switch on'} ${user.name}`" @click="toggleUser(user)"><span class="fas fa-power-off" aria-hidden="true"></span></button>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</template>

<style scoped>
.um-list-controls { flex: 0 0 auto; white-space: nowrap; }
.um-search { width: 19rem; flex: 0 1 19rem; }
.um-add-button { flex: 0 0 auto; }
.um-modal-backdrop { position: fixed; inset: 0; z-index: 1080; display: flex; align-items: center; justify-content: center; padding: 1.25rem; overflow-y: auto; background: rgba(15, 23, 42, .55); }
.um-modal { width: min(100%, 64rem); height: min(90vh, calc(100vh - 2.5rem)); max-height: calc(100vh - 2.5rem); display: flex; flex-direction: column; overflow: hidden; margin: auto; box-shadow: 0 1rem 3rem rgba(0, 0, 0, .2); }
.um-modal > .card-header { position: sticky; top: 0; z-index: 1; display: flex; align-items: center; justify-content: space-between; background: var(--phoenix-emphasis-bg, #fff); }
.um-modal-form { min-height: 0; display: flex; flex: 1 1 auto; flex-direction: column; }
.um-modal-body { min-height: 0; flex: 1 1 auto; overflow-y: auto; }
.um-modal-footer { flex: 0 0 auto; display: flex; align-items: center; gap: 1rem; padding: 1rem 1.25rem; border-top: 1px solid var(--phoenix-border-color, #e3e6ed); background: var(--phoenix-emphasis-bg, #fff); }
.um-publish-option { min-width: 0; }
.um-publish-option .form-text { margin-left: 1.5rem; }
.um-preview { display: block; max-width: 220px; max-height: 120px; object-fit: contain; }
.um-table th { padding: .6rem .75rem; white-space: nowrap; font-size: .75rem; letter-spacing: .04em; text-transform: uppercase; color: var(--phoenix-tertiary-color); border-bottom-width: 1px; }
.um-table td { padding: .55rem .75rem; vertical-align: middle; line-height: 1.3; }
.um-table tbody tr:hover > td { background: var(--phoenix-body-highlight-bg, rgba(0, 0, 0, .03)); }
.um-avatar { width: 2.25rem; height: 2.25rem; border-radius: 50%; object-fit: cover; flex: none; }
.um-avatar-fallback { display: inline-flex; align-items: center; justify-content: center; background: var(--phoenix-secondary-bg, #e3e6ed); color: var(--phoenix-tertiary-color); font-size: .75rem; font-weight: 700; }
.um-desc { max-width: 18rem; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-size: .75rem; }
.um-actions { display: inline-flex; justify-content: flex-end; gap: .35rem; }
.um-actions .btn { width: 1.75rem; height: 1.75rem; padding: 0; display: inline-flex; align-items: center; justify-content: center; font-size: .7rem; }
@media (max-width: 767.98px) {
  .um-table { min-width: 52rem; }
  .um-list-controls { width: 100%; }
  .um-search { width: auto; min-width: 0; flex: 1 1 auto; }
  .um-modal-footer { align-items: stretch; flex-direction: column; }
  .um-modal-footer .d-flex { margin-left: 0 !important; }
}
</style>
