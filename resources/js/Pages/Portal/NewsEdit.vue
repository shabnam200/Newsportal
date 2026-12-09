<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue'
import { Head, Link, useForm, usePage } from '@inertiajs/vue3'
import Icon from '../../Components/Icon.vue'

const props = defineProps({
  newsId: { type: Number, required: true }, article: { type: Object, required: true }, sections: { type: Array, required: true },
  categories: { type: Array, required: true }, reporterOptions: { type: Array, default: () => [] }, newsTypes: { type: Array, required: true }, statusOptions: { type: Object, required: true },
  jqueryUrl: { type: String, required: true }, summernoteUrl: { type: String, required: true }, summernoteCssUrl: { type: String, required: true },
  updateUrl: { type: String, required: true }, managementUrl: { type: String, required: true },
})

const page = usePage()
const blankReporterMetadata = () => ({ meta_title: '', meta_description: '', meta_keywords: '', meta_image: null, clear_meta_image: false })
const form = useForm({
  ...props.article,
  seo_image: null,
  clear_seo_image: false,
  reporter_metadata: Object.fromEntries(props.reporterOptions.map((reporter) => [reporter.id, {
    meta_title: reporter.meta_title || '',
    meta_description: reporter.meta_description || '',
    meta_keywords: reporter.meta_keywords || '',
    meta_image: null,
    clear_meta_image: false,
  }])),
  new_reporter_metadata: [],
  tags: '',
  sections: props.sections.map((section, index) => ({ ...section, image_url: section.image_url || '', image: null, preview_url: null, media_id: section.media_id ?? null, local_key: section.media_id ? `media-${section.media_id}` : `legacy-${index}`, media_type: Number(section.media_type), section_no: section.section_no ?? index + 1 })),
})
const tagItems = ref((props.article.tags || '').split(',').map((tag) => tag.trim()).filter(Boolean))
const tagDraft = ref('')
const lastNewReporterNames = ref([])
const selectedReporters = computed(() => props.reporterOptions.filter((reporter) => form.reporter_ids.map(Number).includes(Number(reporter.id))))
const newReporterNames = computed(() => {
  const names = new Map()
  ;(form.reporter_name || '').split(/[,\n]+/).forEach((value) => {
    const name = value.trim().replace(/\s+/g, ' ')
    if (name && name.length <= 100 && !names.has(name.toLocaleLowerCase())) names.set(name.toLocaleLowerCase(), name)
  })
  return [...names.values()]
})
let summernoteFields = []

function loadScript(src) {
  return new Promise((resolve, reject) => {
    const script = document.createElement('script')
    script.src = src
    script.onload = resolve
    script.onerror = () => reject(new Error(`Could not load ${src}`))
    document.head.appendChild(script)
  })
}

const topCategories = computed(() => props.categories.filter((category) => Number(category.level) === 1))
const subCategories = computed(() => props.categories.filter((category) => Number(category.level) === 2 && Number(category.parent_id) === Number(form.cat_id)))
const subSubCategories = computed(() => props.categories.filter((category) => Number(category.level) === 3 && Number(category.parent_id) === Number(form.cat_child_1)))

onMounted(async () => {
  const root = document.getElementById('portal-inertia')
  let attempts = 0
  const timer = window.setInterval(() => {
    const content = document.querySelector('#app .content')
    attempts += 1
    if (root && content) {
      content.appendChild(root)
      window.clearInterval(timer)
    } else if (attempts >= 300) window.clearInterval(timer)
  }, 100)

  if (!window.jQuery) await loadScript(props.jqueryUrl)
  if (!window.jQuery.fn.summernote) await loadScript(props.summernoteUrl)
  if (!document.getElementById('news-edit-summernote-css')) {
    const css = document.createElement('link')
    css.id = 'news-edit-summernote-css'
    css.rel = 'stylesheet'
    css.href = props.summernoteCssUrl
    document.head.appendChild(css)
  }
  const $ = window.jQuery
  await initEditors()
})

async function initEditors() {
  await nextTick()
  if (!window.jQuery?.fn?.summernote) return
  const $ = window.jQuery
  summernoteFields = [...document.querySelectorAll('.news-edit-summernote')]
  summernoteFields.forEach((field) => {
    if ($(field).next('.note-editor').length) return
    const section = form.sections[Number(field.dataset.sectionIndex)]
    $(field).summernote({
      height: 180,
      toolbar: [['style', ['style']], ['font', ['bold', 'italic', 'underline']], ['para', ['ul', 'ol']], ['insert', ['link']], ['history', ['undo', 'redo']]],
      styleTags: ['p', 'h2', 'h3', 'h4'],
      callbacks: { onChange: (contents) => { if (section) section.text = contents } },
    })
  })
}

onBeforeUnmount(() => {
  form.sections.forEach((section) => {
    if (section.preview_url?.startsWith('blob:')) URL.revokeObjectURL(section.preview_url)
  })
  if (!window.jQuery?.fn?.summernote) return
  summernoteFields.forEach((field) => {
    if (window.jQuery(field).next('.note-editor').length) window.jQuery(field).summernote('destroy')
  })
  summernoteFields = []
})

function reporterLabel(reporter) {
  const same = props.reporterOptions.filter((r) => r.name.toLocaleLowerCase() === reporter.name.toLocaleLowerCase()).length > 1
  return same ? `${reporter.name} (ID ${reporter.id})` : reporter.name
}

function changeCategory() {
  form.cat_child_1 = ''
  form.cat_child_2 = ''
}

function changeSubCategory() {
  form.cat_child_2 = ''
}

function addTag() {
  const tag = tagDraft.value.trim()
  if (!tag) return
  if (tag.length <= 250 && tagItems.value.length < 20 && !tagItems.value.some((existing) => existing.toLocaleLowerCase() === tag.toLocaleLowerCase())) {
    tagItems.value.push(tag)
  }
  tagDraft.value = ''
}

function handleTagKeydown(event) {
  if (event.key === 'Enter' || event.key === ',') {
    event.preventDefault()
    addTag()
  }
}

function removeTag(index) {
  tagItems.value.splice(index, 1)
}

function syncNewReporterMetadata() {
  const previousMetadata = new Map(lastNewReporterNames.value.map((name, index) => [name.toLocaleLowerCase(), form.new_reporter_metadata[index]]))
  const previousLength = lastNewReporterNames.value.length
  form.new_reporter_metadata = newReporterNames.value.map((name, index) => (
    previousMetadata.get(name.toLocaleLowerCase())
    || (previousLength === newReporterNames.value.length ? form.new_reporter_metadata[index] : null)
    || blankReporterMetadata()
  ))
  lastNewReporterNames.value = [...newReporterNames.value]
}

function addSection() {
  if (form.sections.length >= 30) return
  form.sections.push({ media_id: null, local_key: `new-${Date.now()}-${Math.random()}`, section_no: form.sections.length + 1, media_type: 1, caption: '', is_cover: !form.sections.some((section) => Number(section.media_type) === 1 && section.is_cover), media_url: null, preview_url: null, video_link: '', text: '', image: null })
  initEditors()
}

function selectImage(section, event) {
  if (section.preview_url?.startsWith('blob:')) URL.revokeObjectURL(section.preview_url)
  section.image = event.target.files?.[0] || null
  if (section.image) section.image_url = ''
  section.preview_url = section.image ? URL.createObjectURL(section.image) : null
}

function selectImageUrl(section) {
  if (section.image_url.trim()) {
    section.image = null
    section.preview_url = section.image_url.trim()
  } else section.preview_url = null
}

function removeSection(index) {
  if (form.sections[index]?.preview_url?.startsWith('blob:')) URL.revokeObjectURL(form.sections[index].preview_url)
  const field = document.querySelector(`.news-edit-summernote[data-section-index="${index}"]`)
  if (field && window.jQuery?.fn?.summernote && window.jQuery(field).next('.note-editor').length) window.jQuery(field).summernote('destroy')
  form.sections.splice(index, 1)
  if (!form.sections.some((section) => Number(section.media_type) === 1 && section.is_cover)) {
    const firstImage = form.sections.find((section) => Number(section.media_type) === 1)
    if (firstImage) firstImage.is_cover = true
  }
  initEditors()
}

function changeMediaType(section, mediaType) {
  section.media_type = Number(mediaType)
  if (section.media_type !== 1) section.is_cover = false
  if (section.media_type === 1 && !form.sections.some((item) => item !== section && Number(item.media_type) === 1 && item.is_cover)) section.is_cover = true
  if (section.media_type !== 1 && !form.sections.some((item) => Number(item.media_type) === 1 && item.is_cover)) {
    const firstImage = form.sections.find((item) => Number(item.media_type) === 1)
    if (firstImage) firstImage.is_cover = true
  }
}

function applyNewsTypeToSections(event) {
  const typeName = props.newsTypes.find((type) => Number(type.news_type_id) === Number(event.target.value))?.type_name?.toLowerCase() || ''
  const mediaType = typeName.includes('video') ? 2 : 1
  form.sections.forEach((section) => changeMediaType(section, mediaType))
}

function submit() {
  form.tags = tagItems.value.join(', ')
  form.transform((data) => ({
    ...data,
    _method: 'put',
    reporter_metadata: Object.fromEntries(Object.entries(data.reporter_metadata).filter(([id]) => data.reporter_ids.map(Number).includes(Number(id)))),
    new_reporter_metadata: data.new_reporter_metadata.slice(0, newReporterNames.value.length),
    sections: data.sections.map((section, index) => ({ ...section, section_no: index + 1, media_type: Number(section.media_type), is_cover: section.is_cover ? 1 : 0 })),
  }))
  form.post(props.updateUrl, { preserveScroll: true, forceFormData: true })
}
</script>

<template>
  <Head :title="`Edit news #${newsId}`" />
  <div class="news-edit-page">
    <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
      <div><h2 class="mb-2 text-body-emphasis">Edit news</h2><h5 class="text-body-tertiary fw-semibold mb-0">Story #{{ newsId }} · Edit the story and its image or video sections.</h5></div>
      <Link class="btn btn-phoenix-secondary" :href="managementUrl"><Icon name="arrow-left" class="me-2" />Back to news</Link>
    </div>

    <div v-if="page.props.flash?.success" class="alert alert-subtle-success">{{ page.props.flash.success }}</div>
    <div v-if="Object.keys(form.errors).length" class="alert alert-subtle-danger" role="alert"><div v-for="(message, field) in form.errors" :key="field">{{ message }}</div></div>

    <form @submit.prevent="submit">
      <div class="card mb-3"><div class="card-header"><h4 class="card-title mb-0">Category</h4></div><div class="card-body"><div class="row g-3">
        <div class="col-md-4"><label class="form-label">Category <span class="text-danger">*</span></label><select v-model="form.cat_id" class="form-select" name="cat_id" required @change="changeCategory"><option value="">Choose category</option><option v-for="category in topCategories" :key="category.id" :value="category.id">{{ category.name }}{{ !category.status ? ' (inactive)' : '' }}</option></select><div v-if="form.errors.cat_id" class="invalid-feedback d-block">{{ form.errors.cat_id }}</div></div>
        <div class="col-md-4"><label class="form-label">Sub category</label><select v-model="form.cat_child_1" class="form-select" name="cat_child_1" :disabled="!subCategories.length" @change="changeSubCategory"><option value="">Choose sub category</option><option v-for="category in subCategories" :key="category.id" :value="category.id">{{ category.name }}{{ !category.status ? ' (inactive)' : '' }}</option></select><div v-if="form.errors.cat_child_1" class="invalid-feedback d-block">{{ form.errors.cat_child_1 }}</div></div>
        <div class="col-md-4"><label class="form-label">Sub-sub category</label><select v-model="form.cat_child_2" class="form-select" name="cat_child_2" :disabled="!subSubCategories.length"><option value="">Choose sub-sub category</option><option v-for="category in subSubCategories" :key="category.id" :value="category.id">{{ category.name }}{{ !category.status ? ' (inactive)' : '' }}</option></select><div v-if="form.errors.cat_child_2" class="invalid-feedback d-block">{{ form.errors.cat_child_2 }}</div></div>
      </div></div></div>

      <div class="card mb-3"><div class="card-header"><h4 class="card-title mb-0">News info</h4></div><div class="card-body"><div class="row g-3">
        <div class="col-md-4"><label class="form-label">News status</label><select v-model="form.news_status" class="form-select" name="news_status"><option v-for="(label, value) in statusOptions" :key="value" :value="Number(value)">{{ label }}</option></select><div v-if="form.errors.news_status" class="invalid-feedback d-block">{{ form.errors.news_status }}</div></div>
        <div class="col-md-4"><label class="form-label">News type</label><select v-model="form.news_type" class="form-select" name="news_type" @change="applyNewsTypeToSections"><option v-for="type in newsTypes" :key="type.news_type_id" :value="Number(type.news_type_id)">{{ type.type_name }}{{ !type.type_status ? ' (inactive)' : '' }}</option></select><div v-if="form.errors.news_type" class="invalid-feedback d-block">{{ form.errors.news_type }}</div></div>
        <div class="col-md-4"><label class="form-label">News caption</label><input v-model="form.headline_tag" class="form-control" name="headline_tag" maxlength="100"></div>
        <div class="col-12"><label class="form-label">Heading <span class="text-danger">*</span></label><input v-model="form.news_headline" class="form-control" name="news_headline" maxlength="250" required><div v-if="form.errors.news_headline" class="invalid-feedback d-block">{{ form.errors.news_headline }}</div></div>
        <div class="col-12"><label class="form-label">Sub heading</label><input v-model="form.news_sub_headline" class="form-control" name="news_sub_headline" maxlength="400"></div>
        <div class="col-12"><label class="form-label">Brief</label><textarea v-model="form.news_details_brief" class="form-control" name="news_details_brief" maxlength="400" rows="3"></textarea></div>
      </div></div></div>

      <div class="card mb-3"><div class="card-header d-flex justify-content-between align-items-center"><h4 class="card-title mb-0">News details</h4><button type="button" class="btn btn-sm btn-outline-primary" :disabled="form.sections.length >= 30" @click="addSection">+ Add section</button></div><div class="card-body"><div v-for="(section, index) in form.sections" :key="section.local_key" class="news-section-card">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3"><h5 class="mb-0">Para {{ index + 1 }}</h5><button type="button" class="btn btn-sm btn-outline-danger" :disabled="form.sections.length <= 1" @click="removeSection(index)">Remove section</button></div>
        <div class="row g-3 align-items-start mb-3">
          <div class="col-12"><div class="form-check form-switch"><input :id="`media-kind-${index}`" class="form-check-input" type="checkbox" :checked="Number(section.media_type) === 2" @change="changeMediaType(section, $event.target.checked ? 2 : 1)"><label class="form-check-label" :for="`media-kind-${index}`">{{ Number(section.media_type) === 2 ? 'Video para (switch to image)' : 'Image para (switch to video)' }}</label></div></div>
          <template v-if="Number(section.media_type) !== 2">
            <div class="col-md-6">
              <label class="form-label">Image file</label>
              <input class="form-control" type="file" accept=".jpg,.jpeg,.png,.webp,.gif" @change="selectImage(section, $event)">
              <label class="form-label mt-2">Or image URL <span class="text-danger">*</span></label>
              <input v-model="section.image_url" class="form-control" type="url" maxlength="500" placeholder="https://example.com/image.jpg" @input="selectImageUrl(section)">
              <div class="form-text">Upload an image or paste its direct URL. {{ section.media_url ? 'Leave both empty to keep the current image.' : 'Choose a file or enter a URL.' }}</div>
              <img v-if="section.preview_url || section.media_url" class="news-edit-media-preview d-block mt-2" :src="section.preview_url || section.media_url" alt="Selected news image preview">
              <div class="form-text">{{ section.image ? `Selected: ${section.image.name}` : section.image_url ? 'Using the image URL above.' : section.media_url ? 'Current image will be kept.' : 'Choose an image for this section.' }}</div>
              <div v-if="form.errors[`sections.${index}.image`]" class="invalid-feedback d-block">{{ form.errors[`sections.${index}.image`] }}</div>
              <div class="form-check mt-2"><input :id="`cover-${index}`" v-model="section.is_cover" class="form-check-input" type="radio" :value="true" name="news-cover" @change="form.sections.forEach((item) => { if (item !== section) item.is_cover = false })"><label class="form-check-label" :for="`cover-${index}`">Cover image</label></div>
            </div>
            <div class="col-md-6"><label class="form-label">Caption</label><input v-model="section.caption" class="form-control" maxlength="300"></div>
          </template>
          <template v-else>
            <div class="col-md-6"><label class="form-label">Video link <span class="text-danger">*</span></label><input v-model="section.video_link" class="form-control" type="url" maxlength="255" placeholder="https://" required><a v-if="section.video_link" class="form-text d-inline-block" :href="section.video_link" target="_blank" rel="noopener">Open video link</a><div v-if="form.errors[`sections.${index}.video_link`]" class="invalid-feedback d-block">{{ form.errors[`sections.${index}.video_link`] }}</div></div>
            <div class="col-md-6"><label class="form-label">Caption</label><input v-model="section.caption" class="form-control" maxlength="300"></div>
          </template>
        </div>
        <label class="form-label">Section text</label>
        <textarea class="form-control news-edit-summernote" :data-section-index="index" :aria-label="`News section ${index + 1} text`" :value="section.text"></textarea>
        <div v-if="form.errors[`sections.${index}.text`]" class="invalid-feedback d-block">{{ form.errors[`sections.${index}.text`] }}</div>
      </div><div v-if="form.errors.sections" class="invalid-feedback d-block">{{ form.errors.sections }}</div></div></div>

      <div class="card mb-3"><div class="card-header"><h4 class="card-title mb-0">Tags</h4></div><div class="card-body"><label class="form-label">Tags</label><div class="news-tag-input form-control d-flex flex-wrap align-items-center gap-1" @click="$refs.tagInput.focus()"><span v-for="(tag, index) in tagItems" :key="`${tag}-${index}`" class="news-tag-chip">{{ tag }}<button type="button" :aria-label="`Remove ${tag}`" @click.stop="removeTag(index)"><span aria-hidden="true">&times;</span></button></span><input ref="tagInput" v-model="tagDraft" class="news-tag-draft" maxlength="250" placeholder="Type a tag and press Enter" :disabled="tagItems.length >= 20" @keydown="handleTagKeydown"></div><div class="form-text">Press Enter or comma to add a tag. Up to 20 tags, 250 characters each.</div></div></div>
      <div class="card mb-3"><div class="card-header"><h4 class="card-title mb-0">Reporter</h4></div><div class="card-body">
        <label class="form-label">Select reporters</label>
        <div v-if="reporterOptions.length" class="border rounded p-2 mb-2" style="max-height: 220px; overflow-y: auto;">
          <div v-for="reporter in reporterOptions" :key="reporter.id" class="form-check">
            <input :id="`reporter-${reporter.id}`" v-model="form.reporter_ids" class="form-check-input" type="checkbox" :value="reporter.id">
            <label class="form-check-label" :for="`reporter-${reporter.id}`">{{ reporterLabel(reporter) }}</label>
          </div>
        </div>
        <p v-else class="text-body-tertiary fs-9">No reporters saved yet.</p>
        <div v-if="form.errors.reporter_ids" class="invalid-feedback d-block mb-2">{{ form.errors.reporter_ids }}</div>
        <label class="form-label">New reporter</label>
        <input v-model="form.reporter_name" class="form-control" name="reporter_name" maxlength="1000" placeholder="Type a name" @input="syncNewReporterMetadata">
        <div class="form-text">Not in the list? Type the name here. Separate several names with commas. If a different person has the same name as someone in the list, add a detail, e.g. "Rahim (Sylhet)".</div>
        <div v-if="form.errors.reporter_name" class="invalid-feedback d-block">{{ form.errors.reporter_name }}</div>
        <hr class="my-3">
        <h5 class="mb-2">Reporter metadata <small class="text-body-tertiary">(optional)</small></h5>
        <p class="form-text">Each reporter has separate metadata. Blank fields use the Portal Info defaults.</p>
        <div v-for="reporter in selectedReporters" :key="reporter.id" class="border rounded p-3 mb-3">
          <h6 class="mb-3">{{ reporter.name }}</h6>
          <div class="row g-3">
            <div class="col-md-6"><label class="form-label">Meta title</label><input v-model="form.reporter_metadata[reporter.id].meta_title" class="form-control" :name="`reporter_metadata[${reporter.id}][meta_title]`" maxlength="255"><div v-if="form.errors[`reporter_metadata.${reporter.id}.meta_title`]" class="invalid-feedback d-block">{{ form.errors[`reporter_metadata.${reporter.id}.meta_title`] }}</div></div>
            <div class="col-md-6"><label class="form-label">Meta keywords</label><input v-model="form.reporter_metadata[reporter.id].meta_keywords" class="form-control" :name="`reporter_metadata[${reporter.id}][meta_keywords]`" maxlength="500"><div v-if="form.errors[`reporter_metadata.${reporter.id}.meta_keywords`]" class="invalid-feedback d-block">{{ form.errors[`reporter_metadata.${reporter.id}.meta_keywords`] }}</div></div>
            <div class="col-md-6"><label class="form-label">Meta description</label><textarea v-model="form.reporter_metadata[reporter.id].meta_description" class="form-control" :name="`reporter_metadata[${reporter.id}][meta_description]`" maxlength="500" rows="2"></textarea><div v-if="form.errors[`reporter_metadata.${reporter.id}.meta_description`]" class="invalid-feedback d-block">{{ form.errors[`reporter_metadata.${reporter.id}.meta_description`] }}</div></div>
            <div class="col-md-6">
              <label class="form-label">Meta image</label>
              <input class="form-control" type="file" accept="image/jpeg,image/png,image/webp,image/gif,image/bmp" @input="form.reporter_metadata[reporter.id].meta_image = $event.target.files[0] || null; form.reporter_metadata[reporter.id].clear_meta_image = false">
              <img v-if="reporter.meta_image_url && !form.reporter_metadata[reporter.id].clear_meta_image && !form.reporter_metadata[reporter.id].meta_image" class="news-edit-media-preview d-block mt-2" :src="reporter.meta_image_url" alt="Current reporter meta image">
              <div v-if="form.reporter_metadata[reporter.id].meta_image" class="form-text">Selected: {{ form.reporter_metadata[reporter.id].meta_image.name }}</div>
              <div v-if="reporter.meta_image_url && !form.reporter_metadata[reporter.id].meta_image" class="form-check mt-2"><input :id="`clear-reporter-image-${reporter.id}`" v-model="form.reporter_metadata[reporter.id].clear_meta_image" class="form-check-input" type="checkbox"><label class="form-check-label" :for="`clear-reporter-image-${reporter.id}`">Remove current meta image</label></div>
              <div v-if="form.errors[`reporter_metadata.${reporter.id}.meta_image`]" class="invalid-feedback d-block">{{ form.errors[`reporter_metadata.${reporter.id}.meta_image`] }}</div>
            </div>
          </div>
        </div>
        <div v-for="(name, index) in newReporterNames" :key="`new-reporter-${name.toLocaleLowerCase()}`" class="border rounded p-3 mb-3">
          <h6 class="mb-3">{{ name }} <small class="text-body-tertiary">(new reporter)</small></h6>
          <div class="row g-3">
            <div class="col-md-6"><label class="form-label">Meta title</label><input v-model="form.new_reporter_metadata[index].meta_title" class="form-control" :name="`new_reporter_metadata[${index}][meta_title]`" maxlength="255"><div v-if="form.errors[`new_reporter_metadata.${index}.meta_title`]" class="invalid-feedback d-block">{{ form.errors[`new_reporter_metadata.${index}.meta_title`] }}</div></div>
            <div class="col-md-6"><label class="form-label">Meta keywords</label><input v-model="form.new_reporter_metadata[index].meta_keywords" class="form-control" :name="`new_reporter_metadata[${index}][meta_keywords]`" maxlength="500"><div v-if="form.errors[`new_reporter_metadata.${index}.meta_keywords`]" class="invalid-feedback d-block">{{ form.errors[`new_reporter_metadata.${index}.meta_keywords`] }}</div></div>
            <div class="col-md-6"><label class="form-label">Meta description</label><textarea v-model="form.new_reporter_metadata[index].meta_description" class="form-control" :name="`new_reporter_metadata[${index}][meta_description]`" maxlength="500" rows="2"></textarea><div v-if="form.errors[`new_reporter_metadata.${index}.meta_description`]" class="invalid-feedback d-block">{{ form.errors[`new_reporter_metadata.${index}.meta_description`] }}</div></div>
            <div class="col-md-6"><label class="form-label">Meta image</label><input class="form-control" type="file" accept="image/jpeg,image/png,image/webp,image/gif,image/bmp" @input="form.new_reporter_metadata[index].meta_image = $event.target.files[0] || null"><div v-if="form.new_reporter_metadata[index].meta_image" class="form-text">Selected: {{ form.new_reporter_metadata[index].meta_image.name }}</div><div v-if="form.errors[`new_reporter_metadata.${index}.meta_image`]" class="invalid-feedback d-block">{{ form.errors[`new_reporter_metadata.${index}.meta_image`] }}</div></div>
          </div>
        </div>
      </div></div>
      <div class="card mb-3"><div class="card-header"><h4 class="card-title mb-0">News source</h4></div><div class="card-body row g-3"><div class="col-md-6"><label class="form-label">Source</label><input v-model="form.news_source" class="form-control" name="news_source" maxlength="150"></div><div class="col-md-6"><label class="form-label">Source link</label><input v-model="form.news_source_link" class="form-control" name="news_source_link" type="url" maxlength="500"><div v-if="form.errors.news_source_link" class="invalid-feedback d-block">{{ form.errors.news_source_link }}</div></div></div></div>

      <div class="card mb-3"><div class="card-header"><h4 class="card-title mb-0">News SEO metadata <small class="text-body-tertiary">(optional)</small></h4></div><div class="card-body"><div class="row g-3">
        <div class="col-md-6"><label class="form-label">Meta title</label><input v-model="form.seo_title" class="form-control" name="seo_title" maxlength="250"><div v-if="form.errors.seo_title" class="invalid-feedback d-block">{{ form.errors.seo_title }}</div></div>
        <div class="col-md-6"><label class="form-label">Meta keywords</label><input v-model="form.seo_keyword" class="form-control" name="seo_keyword" maxlength="350"><div v-if="form.errors.seo_keyword" class="invalid-feedback d-block">{{ form.errors.seo_keyword }}</div></div>
        <div class="col-md-6"><label class="form-label">Meta description</label><textarea v-model="form.seo_description" class="form-control" name="seo_description" maxlength="400" rows="3"></textarea><div v-if="form.errors.seo_description" class="invalid-feedback d-block">{{ form.errors.seo_description }}</div></div>
        <div class="col-md-6">
          <label class="form-label">Meta image</label>
          <input class="form-control" type="file" accept="image/jpeg,image/png,image/webp,image/gif,image/bmp" @input="form.seo_image = $event.target.files[0] || null; form.clear_seo_image = false">
          <img v-if="article.seo_image_url && !form.clear_seo_image && !form.seo_image" class="news-edit-media-preview d-block mt-2" :src="article.seo_image_url" alt="Current meta image">
          <div v-if="form.seo_image" class="form-text">Selected: {{ form.seo_image.name }}</div>
          <div v-if="article.seo_image_url && !form.seo_image" class="form-check mt-2"><input id="clear-seo-image" v-model="form.clear_seo_image" class="form-check-input" type="checkbox"><label class="form-check-label" for="clear-seo-image">Remove current meta image</label></div>
          <div v-if="form.errors.seo_image" class="invalid-feedback d-block">{{ form.errors.seo_image }}</div>
          <div class="form-text">If left blank, the news cover photo is used (then the portal default image).</div>
        </div>
      </div></div></div>

      <div class="d-grid d-sm-flex justify-content-sm-end gap-2 mb-4"><Link class="btn btn-phoenix-secondary" :href="managementUrl">Cancel</Link><button class="btn btn-primary" type="submit" :disabled="form.processing"><span v-if="form.processing" class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span>Save changes</button></div>
    </form>
  </div>
</template>

<style scoped>
.news-section-card { border: 1px solid var(--phoenix-border-color); border-radius: .5rem; padding: 1rem; margin-bottom: 1rem; }
.news-section-card:last-child { margin-bottom: 0; }
@media (max-width: 575.98px) { .news-section-card { padding: .75rem; } }
.news-edit-media-preview { display: block; width: 5rem; height: 4rem; object-fit: cover; border-radius: .35rem; background: var(--phoenix-secondary-bg); }
.news-edit-page :deep(.note-editor) { border-color: var(--phoenix-border-color); background: var(--phoenix-emphasis-bg); }
.news-edit-page :deep(.note-toolbar), .news-edit-page :deep(.note-editing-area), .news-edit-page :deep(.note-statusbar) { background: var(--phoenix-card-bg); color: var(--phoenix-body-color); border-color: var(--phoenix-border-color); }
.news-edit-page :deep(.note-editable) { color: var(--phoenix-body-color); }
.news-tag-input { min-height: 2.75rem; height: auto; cursor: text; }
.news-tag-chip { display: inline-flex; align-items: center; gap: .3rem; padding: .15rem .4rem .15rem .6rem; border-radius: .3rem; background: var(--phoenix-primary-bg-subtle); color: var(--phoenix-emphasis-color); font-size: .8rem; }
.news-tag-chip button { display: inline-flex; align-items: center; justify-content: center; width: 1rem; height: 1rem; border: 0; padding: 0; background: transparent; color: var(--phoenix-secondary-color); line-height: 1; cursor: pointer; }
.news-tag-draft { flex: 1 1 10rem; min-width: 8rem; border: 0; outline: 0; padding: .2rem; background: transparent; color: var(--phoenix-body-color); }
</style>
