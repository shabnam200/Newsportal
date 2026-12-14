<script setup>
import { Link, router, useForm, usePage } from '@inertiajs/vue3'
import { onMounted, ref } from 'vue'

const props = defineProps({
  ads: { type: Object, required: true },
  categories: { type: Array, required: true },
  pages: { type: Object, required: true },
  storeUrl: { type: String, required: true },
})

const page = usePage()
const editingAd = ref(null)
const formOpen = ref(false)
const imageInputKey = ref(0)
const form = useForm({
  ad_page: 'HOM',
  ad_position: 'top_banner',
  cat_id: '',
  ad_title: '',
  ad_link: '',
  ad_size: '',
  ad_status: 1,
  ad_start_date: '',
  ad_end_date: '',
  ad_image: null,
})

onMounted(() => {
  const root = document.getElementById('portal-inertia')
  const content = document.querySelector('#app .content')
  if (root && content && root.parentElement !== content) content.appendChild(root)
})

function resetForm() {
  form.reset()
  form.clearErrors()
  form.ad_page = 'HOM'
  form.ad_position = 'top_banner'
  form.ad_status = 1
  imageInputKey.value += 1
}

function openCreate() {
  editingAd.value = null
  resetForm()
  formOpen.value = true
}

function openEdit(ad) {
  editingAd.value = ad
  formOpen.value = true
  form.clearErrors()
  form.ad_page = ad.ad_page
  form.ad_position = ad.ad_position || Object.keys(props.pages[ad.ad_page]?.positions || {})[0]
  form.cat_id = ad.cat_id || ''
  form.ad_title = ad.ad_title
  form.ad_link = ad.ad_link || ''
  form.ad_size = ad.ad_size ?? ''
  form.ad_status = Number(ad.ad_status) === 1 ? 1 : 0
  form.ad_start_date = ad.ad_start_date
  form.ad_end_date = ad.ad_end_date
  form.ad_image = null
  imageInputKey.value += 1
}

function closeForm() {
  formOpen.value = false
  editingAd.value = null
  resetForm()
}

function pageChanged() {
  const positions = props.pages[form.ad_page]?.positions || {}
  if (!positions[form.ad_position]) form.ad_position = Object.keys(positions)[0] || ''
  if (form.ad_page !== 'CAT') form.cat_id = ''
}

function save() {
  const options = {
    forceFormData: true,
    preserveScroll: true,
    onSuccess: closeForm,
  }
  if (editingAd.value) {
    form.transform((data) => ({ ...data, _method: 'put' })).post(editingAd.value.update_url, options)
  } else {
    form.transform((data) => data).post(props.storeUrl, options)
  }
}

function removeAd(ad) {
  if (!window.confirm(`Delete "${ad.ad_title}" and its image?`)) return
  router.delete(ad.delete_url, { preserveScroll: true })
}

function showPageLink(link, index, links) {
  return link.active || index === 0 || index === links.length - 1
}
</script>

<template>
  <div class="ad-management-page">
    <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
      <div>
        <h2 class="mb-2 text-body-emphasis">Ad Management</h2>
        <h5 class="text-body-tertiary fw-semibold mb-0">Manage creatives, page targeting, and placements</h5>
      </div>
      <button class="btn btn-primary" type="button" @click="openCreate">
        <span class="fa-solid fa-plus me-2" aria-hidden="true"></span>Add advertisement
      </button>
    </div>

    <div v-if="page.props.flash?.success" class="alert alert-subtle-success" role="status">{{ page.props.flash.success }}</div>
    <div v-if="Object.keys(page.props.errors || {}).length" class="alert alert-subtle-danger" role="alert">
      <div v-for="(message, field) in page.props.errors" :key="field">{{ message }}</div>
    </div>

    <div v-if="formOpen" class="ad-modal-layer" role="presentation" @click.self="closeForm" @keydown.esc="closeForm">
      <div class="modal d-block" role="dialog" aria-modal="true" aria-labelledby="adModalTitle">
        <div class="modal-dialog modal-dialog-centered modal-xl">
          <div class="modal-content ad-form-modal">
            <div class="modal-header">
              <h5 id="adModalTitle" class="modal-title">{{ editingAd ? 'Edit advertisement' : 'New advertisement' }}</h5>
              <button type="button" class="btn-close" aria-label="Close" @click="closeForm"></button>
            </div>
            <form @submit.prevent="save">
              <div class="modal-body">
                <div class="row g-3">
                  <div class="col-md-6">
                    <label class="form-label" for="ad-page">Page <span class="text-danger">*</span></label>
                    <select id="ad-page" v-model="form.ad_page" class="form-select" :class="{ 'is-invalid': form.errors.ad_page }" required @change="pageChanged">
                      <option v-for="(item, code) in pages" :key="code" :value="code">{{ item.label }}</option>
                    </select>
                    <div v-if="form.errors.ad_page" class="invalid-feedback">{{ form.errors.ad_page }}</div>
                  </div>
                  <div class="col-md-6">
                    <label class="form-label" for="ad-position">Placement <span class="text-danger">*</span></label>
                    <select id="ad-position" v-model="form.ad_position" class="form-select" :class="{ 'is-invalid': form.errors.ad_position }" required>
                      <option v-for="(label, code) in pages[form.ad_page]?.positions || {}" :key="code" :value="code">{{ label }}</option>
                    </select>
                    <div v-if="form.errors.ad_position" class="invalid-feedback d-block">{{ form.errors.ad_position }}</div>
                  </div>
                  <div v-if="form.ad_page === 'CAT'" class="col-md-6">
                    <label class="form-label" for="ad-category">Target category <span class="text-body-tertiary">(optional)</span></label>
                    <select id="ad-category" v-model="form.cat_id" class="form-select" :class="{ 'is-invalid': form.errors.cat_id }">
                      <option value="">All categories</option>
                      <option v-for="category in categories" :key="category.id" :value="category.id">{{ category.name }}</option>
                    </select>
                    <div v-if="form.errors.cat_id" class="invalid-feedback d-block">{{ form.errors.cat_id }}</div>
                  </div>
                  <div class="col-md-6">
                    <label class="form-label" for="ad-title">Ad title <span class="text-danger">*</span></label>
                    <input id="ad-title" v-model="form.ad_title" class="form-control" :class="{ 'is-invalid': form.errors.ad_title }" maxlength="250" required>
                    <div v-if="form.errors.ad_title" class="invalid-feedback">{{ form.errors.ad_title }}</div>
                  </div>
                  <div class="col-md-6">
                    <label class="form-label" for="ad-link">Click-through URL</label>
                    <input id="ad-link" v-model="form.ad_link" class="form-control" :class="{ 'is-invalid': form.errors.ad_link }" type="url" maxlength="500" placeholder="https://example.com">
                    <div v-if="form.errors.ad_link" class="invalid-feedback">{{ form.errors.ad_link }}</div>
                  </div>
                  <div class="col-md-6">
                    <label class="form-label" for="ad-size">Ad size code</label>
                    <input id="ad-size" v-model="form.ad_size" class="form-control" :class="{ 'is-invalid': form.errors.ad_size }" type="number" min="0" max="2147483647">
                    <div v-if="form.errors.ad_size" class="invalid-feedback">{{ form.errors.ad_size }}</div>
                    <div class="form-text">Optional legacy numeric code; its existing meanings are preserved.</div>
                  </div>
                  <div class="col-md-6">
                    <label class="form-label" for="ad-status">Status <span class="text-danger">*</span></label>
                    <select id="ad-status" v-model.number="form.ad_status" class="form-select" :class="{ 'is-invalid': form.errors.ad_status }" required>
                      <option :value="1">Active</option>
                      <option :value="0">Inactive</option>
                    </select>
                    <div v-if="form.errors.ad_status" class="invalid-feedback">{{ form.errors.ad_status }}</div>
                  </div>
                  <div class="col-sm-6">
                    <label class="form-label" for="ad-start-date">Start date <span class="text-danger">*</span></label>
                    <input id="ad-start-date" v-model="form.ad_start_date" class="form-control" :class="{ 'is-invalid': form.errors.ad_start_date }" type="date" required>
                    <div v-if="form.errors.ad_start_date" class="invalid-feedback">{{ form.errors.ad_start_date }}</div>
                  </div>
                  <div class="col-sm-6">
                    <label class="form-label" for="ad-end-date">End date <span class="text-danger">*</span></label>
                    <input id="ad-end-date" v-model="form.ad_end_date" class="form-control" :class="{ 'is-invalid': form.errors.ad_end_date }" type="date" required>
                    <div v-if="form.errors.ad_end_date" class="invalid-feedback">{{ form.errors.ad_end_date }}</div>
                  </div>
                  <div class="col-12">
                    <label class="form-label" for="ad-image">Creative image <span v-if="!editingAd" class="text-danger">*</span></label>
                    <input :key="imageInputKey" id="ad-image" class="form-control" :class="{ 'is-invalid': form.errors.ad_image }" type="file" accept="image/jpeg,image/png,image/webp,image/gif,image/bmp" :required="!editingAd || !editingAd.image_url" @input="form.ad_image = $event.target.files[0] || null">
                    <div v-if="form.errors.ad_image" class="invalid-feedback d-block">{{ form.errors.ad_image }}</div>
                    <div class="form-text">JPG, PNG, WebP, GIF, or BMP; maximum 10 MB. An available creative is kept when no replacement is selected.</div>
                    <img v-if="editingAd?.image_url" :src="editingAd.image_url" class="ad-image-preview mt-2" alt="Current advertisement creative">
                  </div>
                </div>
              </div>
              <div class="modal-footer">
                <button class="btn btn-phoenix-secondary" type="button" :disabled="form.processing" @click="closeForm">Cancel</button>
                <button class="btn btn-primary" type="submit" :disabled="form.processing">
                  {{ form.processing ? 'Saving…' : (editingAd ? 'Save changes' : 'Create advertisement') }}
                </button>
              </div>
            </form>
          </div>
        </div>
      </div>
    </div>

    <div class="card">
      <div class="card-header">
        <h4 class="card-title mb-0">Advertisements <span class="text-body-tertiary fw-normal">({{ ads.total }})</span></h4>
      </div>
      <div v-if="ads.data.length" class="table-responsive">
        <table class="table table-hover align-middle mb-0">
          <thead>
            <tr>
              <th class="ps-3">Creative / title</th>
              <th>Page and placement</th>
              <th class="d-none d-lg-table-cell">Category</th>
              <th class="d-none d-md-table-cell">Schedule</th>
              <th>Status</th>
              <th class="text-end pe-3">Actions</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="ad in ads.data" :key="ad.ad_id">
              <td class="ps-3">
                <div class="d-flex align-items-center gap-3">
                  <img v-if="ad.image_url" :src="ad.image_url" class="ad-list-image" alt="" loading="lazy">
                  <span v-else class="ad-list-image ad-list-image-empty fa-regular fa-image" aria-hidden="true"></span>
                  <div class="min-w-0">
                    <div class="fw-semibold text-truncate">{{ ad.ad_title }}</div>
                    <small class="text-body-tertiary">#{{ ad.ad_id }}</small>
                  </div>
                </div>
              </td>
              <td><div class="fw-semibold">{{ ad.page_label }}</div><small class="text-body-tertiary">{{ ad.position_label }}</small></td>
              <td class="d-none d-lg-table-cell">{{ ad.category_name || 'All categories' }}</td>
              <td class="d-none d-md-table-cell"><small>{{ ad.ad_start_date }} – {{ ad.ad_end_date }}</small></td>
              <td><span class="badge badge-phoenix" :class="Number(ad.ad_status) === 1 ? 'badge-phoenix-success' : 'badge-phoenix-secondary'">{{ Number(ad.ad_status) === 1 ? 'Active' : 'Inactive' }}</span></td>
              <td class="text-end pe-3 text-nowrap">
                <button class="btn btn-sm btn-phoenix-secondary me-1" type="button" @click="openEdit(ad)">Edit</button>
                <button class="btn btn-sm btn-phoenix-danger" type="button" @click="removeAd(ad)">Delete</button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
      <div v-else class="card-body text-center py-5">
        <div class="fa-solid fa-bullhorn fs-3 text-body-tertiary mb-2" aria-hidden="true"></div>
        <h5>No advertisements yet</h5>
        <p class="text-body-tertiary mb-3">Create an ad to choose the page and placement where it should appear.</p>
        <button class="btn btn-primary" type="button" @click="openCreate">Add advertisement</button>
      </div>
      <div v-if="ads.last_page > 1" class="card-footer d-flex flex-wrap align-items-center justify-content-between gap-3">
        <small class="text-body-tertiary">Showing {{ ads.from }}–{{ ads.to }} of {{ ads.total }}</small>
        <nav aria-label="Advertisement pages">
          <ul class="pagination pagination-sm mb-0">
            <li v-for="(link, index) in ads.links" :key="index" class="page-item" :class="[{ active: link.active, disabled: !link.url }, showPageLink(link, index, ads.links) ? '' : 'd-none d-sm-block']">
              <Link class="page-link" :href="link.url || '#'" preserve-scroll><span v-html="link.label"></span></Link>
            </li>
          </ul>
        </nav>
      </div>
    </div>
  </div>
</template>

<style scoped>
.ad-modal-layer { position:fixed; inset:0; z-index:1080; overflow-y:auto; padding:1rem; background:rgba(15, 23, 42, .55); }
.ad-modal-layer > .modal { position:static; display:block; width:100%; height:auto; overflow:visible; }
.ad-modal-layer .modal-dialog { width:min(1050px, 100%); max-width:100%; height:min(820px, calc(100vh - 2rem)); margin:auto; }
.ad-modal-layer .modal-content { display:flex; flex-direction:column; height:100%; min-height:0; }
.ad-form-modal > form { display:flex; flex:1 1 auto; flex-direction:column; min-height:0; }
.ad-modal-layer .modal-header,.ad-modal-layer .modal-footer { flex:none; }
.ad-modal-layer .modal-body { flex:1 1 0; min-height:0; overflow-x:hidden; overflow-y:auto; overscroll-behavior:contain; }
.ad-image-preview { max-width: min(100%, 24rem); max-height: 10rem; object-fit: contain; border: 1px solid var(--phoenix-border-color); border-radius: .5rem; }
.ad-list-image { flex: none; width: 4.5rem; height: 3rem; object-fit: contain; border-radius: .35rem; background: var(--phoenix-secondary-bg); }
.ad-list-image-empty { display: inline-flex; align-items: center; justify-content: center; color: var(--phoenix-tertiary-color); }
</style>
