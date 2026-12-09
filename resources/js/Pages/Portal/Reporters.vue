<script setup>
import { computed, onMounted, ref } from 'vue'
import { Head, useForm, usePage } from '@inertiajs/vue3'

const props = defineProps({
  reporterOptions: { type: Array, required: true },
  storeUrl: { type: String, required: true },
  updateUrl: { type: String, required: true },
})

const page = usePage()
const editingId = ref(null)
const search = ref('')
const form = useForm({
  name: '',
  meta_title: '',
  meta_description: '',
  meta_keywords: '',
  meta_image: null,
  clear_meta_image: false,
})

const filteredReporters = computed(() => {
  const query = search.value.trim().toLocaleLowerCase()
  return props.reporterOptions.filter((reporter) => !query || reporter.name.toLocaleLowerCase().includes(query))
})
const editingReporter = computed(() => props.reporterOptions.find((reporter) => Number(reporter.id) === Number(editingId.value)) || null)

onMounted(() => {
  const root = document.getElementById('portal-inertia')
  const content = document.querySelector('#app .content')
  if (root && content && root.parentElement !== content) content.appendChild(root)
})

function resetForm() {
  editingId.value = null
  form.reset()
  form.clearErrors()
}

function editReporter(reporter) {
  editingId.value = reporter.id
  form.name = reporter.name
  form.meta_title = reporter.meta_title || ''
  form.meta_description = reporter.meta_description || ''
  form.meta_keywords = reporter.meta_keywords || ''
  form.meta_image = null
  form.clear_meta_image = false
  form.clearErrors()
  window.scrollTo({ top: 0, behavior: 'smooth' })
}

function submit() {
  if (editingId.value) {
    form.transform((data) => ({ ...data, _method: 'put' }))
      .post(`${props.updateUrl}/${editingId.value}`, { forceFormData: true, preserveScroll: true, onSuccess: resetForm })
  } else {
    form.transform((data) => data)
      .post(props.storeUrl, { forceFormData: true, preserveScroll: true, onSuccess: resetForm })
  }
}
</script>

<template>
  <Head title="Reporters" />
  <div class="reporters-page">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
      <div>
        <h2 class="mb-1 text-body-emphasis">Reporters</h2>
        <p class="mb-0 text-body-tertiary">Manage reporter profiles and their optional SEO metadata.</p>
      </div>
      <span class="badge badge-phoenix badge-phoenix-secondary">{{ reporterOptions.length }} reporters</span>
    </div>

    <div v-if="page.props.flash?.success" class="alert alert-subtle-success" role="status">{{ page.props.flash.success }}</div>

    <div class="card mb-4">
      <div class="card-header">
        <h4 class="card-title mb-0">{{ editingId ? 'Edit reporter' : 'Add reporter' }}</h4>
      </div>
      <form class="card-body" @submit.prevent="submit">
        <div class="row g-3">
          <div class="col-12">
            <label class="form-label" for="reporter-name">Reporter name <span class="text-danger">*</span></label>
            <input id="reporter-name" v-model="form.name" class="form-control" maxlength="100" required>
            <div v-if="form.errors.name" class="invalid-feedback d-block">{{ form.errors.name }}</div>
          </div>
          <div class="col-md-6">
            <label class="form-label" for="reporter-meta-title">Meta title</label>
            <input id="reporter-meta-title" v-model="form.meta_title" class="form-control" maxlength="255">
            <div v-if="form.errors.meta_title" class="invalid-feedback d-block">{{ form.errors.meta_title }}</div>
          </div>
          <div class="col-md-6">
            <label class="form-label" for="reporter-meta-keywords">Meta keywords</label>
            <input id="reporter-meta-keywords" v-model="form.meta_keywords" class="form-control" maxlength="500">
            <div v-if="form.errors.meta_keywords" class="invalid-feedback d-block">{{ form.errors.meta_keywords }}</div>
          </div>
          <div class="col-md-6">
            <label class="form-label" for="reporter-meta-description">Meta description</label>
            <textarea id="reporter-meta-description" v-model="form.meta_description" class="form-control" maxlength="500" rows="3"></textarea>
            <div v-if="form.errors.meta_description" class="invalid-feedback d-block">{{ form.errors.meta_description }}</div>
          </div>
          <div class="col-md-6">
            <label class="form-label" for="reporter-meta-image">Meta image</label>
            <input id="reporter-meta-image" class="form-control" type="file" accept="image/jpeg,image/png,image/webp,image/gif,image/bmp" @input="form.meta_image = $event.target.files[0] || null; form.clear_meta_image = false">
            <img v-if="editingReporter?.meta_image_url && !form.clear_meta_image && !form.meta_image" class="reporter-meta-preview mt-2" :src="editingReporter.meta_image_url" alt="Current reporter meta image">
            <div v-if="form.meta_image" class="form-text">Selected: {{ form.meta_image.name }}</div>
            <div v-if="editingReporter?.meta_image_url && !form.meta_image" class="form-check mt-2">
              <input id="clear-reporter-meta-image" v-model="form.clear_meta_image" class="form-check-input" type="checkbox">
              <label class="form-check-label" for="clear-reporter-meta-image">Remove current meta image</label>
            </div>
            <div v-if="form.errors.meta_image" class="invalid-feedback d-block">{{ form.errors.meta_image }}</div>
            <div class="form-text">A blank title uses the reporter name and Portal Info title. Blank description, keywords, and image use Portal Info defaults.</div>
          </div>
        </div>
        <div class="d-flex justify-content-end gap-2 mt-4">
          <button v-if="editingId" class="btn btn-phoenix-secondary" type="button" @click="resetForm">Cancel edit</button>
          <button class="btn btn-primary" type="submit" :disabled="form.processing">
            <span v-if="form.processing" class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span>
            {{ editingId ? 'Save reporter' : 'Add reporter' }}
          </button>
        </div>
      </form>
    </div>

    <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-3">
      <div>
        <h4 class="mb-1 text-body-emphasis">Reporter list</h4>
        <p class="mb-0 text-body-tertiary fs-9">Edit a reporter profile or review its metadata status.</p>
      </div>
      <div class="reporter-search search-box">
        <div class="position-relative">
          <input v-model="search" class="form-control search-input" type="search" placeholder="Search reporters" aria-label="Search reporters">
          <span class="fas fa-search search-box-icon" aria-hidden="true"></span>
        </div>
      </div>
    </div>

    <div class="mx-n4 px-4 mx-lg-n6 px-lg-6 bg-body-emphasis border-top border-bottom border-translucent position-relative top-1">
      <div class="table-responsive scrollbar mx-n1 px-1">
        <table class="table fs-9 mb-0 reporter-table">
          <colgroup><col style="width:25%"><col style="width:33%"><col style="width:30%"><col style="width:12%"></colgroup>
          <thead><tr><th scope="col" class="ps-3">Reporter</th><th scope="col">Meta title</th><th scope="col">Metadata</th><th scope="col" class="text-end pe-3">Actions</th></tr></thead>
          <tbody>
            <tr v-if="!filteredReporters.length">
              <td colspan="4" class="text-center text-body-tertiary py-5">
                {{ reporterOptions.length ? 'No reporters match your search.' : 'No reporters yet. Add one above or enter a new name in News Entry.' }}
              </td>
            </tr>
            <tr v-for="reporter in filteredReporters" :key="reporter.id">
              <td class="ps-3"><span class="fw-semibold text-body-emphasis">{{ reporter.name }}</span></td>
              <td class="text-body-tertiary text-break">{{ reporter.meta_title || 'Reporter name + portal title' }}</td>
              <td class="reporter-metadata-cell">
                <span v-if="reporter.meta_image_url" class="badge badge-phoenix fs-10 badge-phoenix-success me-1">Image</span>
                <span v-if="reporter.meta_description" class="badge badge-phoenix fs-10 badge-phoenix-info me-1">Description</span>
                <span v-if="reporter.meta_keywords" class="badge badge-phoenix fs-10 badge-phoenix-secondary">Keywords</span>
                <span v-if="!reporter.meta_image_url && !reporter.meta_description && !reporter.meta_keywords" class="text-body-tertiary">Using defaults</span>
              </td>
              <td class="text-end pe-3">
                <div class="reporter-actions">
                  <button class="btn btn-phoenix-secondary" type="button" title="Edit reporter" :aria-label="`Edit ${reporter.name}`" @click="editReporter(reporter)"><span class="fas fa-pen" aria-hidden="true"></span></button>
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
.reporter-search { width: min(100%, 19rem); }
.reporter-meta-preview { display: block; max-width: 220px; max-height: 120px; object-fit: contain; }
.reporter-table th { padding: .6rem .75rem; white-space: nowrap; font-size: .75rem; letter-spacing: .04em; text-transform: uppercase; color: var(--phoenix-tertiary-color); border-bottom-width: 1px; }
.reporter-table td { padding: .55rem .75rem; vertical-align: middle; line-height: 1.3; }
.reporter-table tbody tr:hover > td { background: var(--phoenix-body-highlight-bg, rgba(0, 0, 0, .03)); }
.reporter-metadata-cell { min-width: 12rem; }
.reporter-actions { display: inline-flex; justify-content: flex-end; gap: .35rem; }
.reporter-actions .btn { width: 1.75rem; height: 1.75rem; padding: 0; display: inline-flex; align-items: center; justify-content: center; font-size: .7rem; }
@media (max-width: 767.98px) {
  .reporter-table colgroup { display: none; }
  .reporter-table { min-width: 48rem; }
  .reporter-table td:nth-child(2) { min-width: 12rem; }
}
</style>
