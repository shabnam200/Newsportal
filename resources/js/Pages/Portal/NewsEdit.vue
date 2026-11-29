<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { Head, Link, useForm, usePage } from '@inertiajs/vue3'
import Icon from '../../Components/Icon.vue'

const props = defineProps({
  newsId: { type: Number, required: true }, article: { type: Object, required: true }, sections: { type: Array, required: true },
  categories: { type: Array, required: true }, reporterOptions: { type: Array, default: () => [] }, newsTypes: { type: Array, required: true }, statusOptions: { type: Object, required: true },
  jqueryUrl: { type: String, required: true }, summernoteUrl: { type: String, required: true }, summernoteCssUrl: { type: String, required: true },
  updateUrl: { type: String, required: true }, managementUrl: { type: String, required: true },
})

const page = usePage()
const form = useForm({
  ...props.article,
  tags: '',
  sections: props.sections.map((section) => ({ ...section, image: null })),
})
const tagItems = ref((props.article.tags || '').split(',').map((tag) => tag.trim()).filter(Boolean))
const tagDraft = ref('')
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
  summernoteFields = [...document.querySelectorAll('.news-edit-summernote')]
  summernoteFields.forEach((field, index) => {
    $(field).summernote({
      height: 180,
      toolbar: [['style', ['style']], ['font', ['bold', 'italic', 'underline']], ['para', ['ul', 'ol']], ['insert', ['link']], ['history', ['undo', 'redo']]],
      styleTags: ['p', 'h2', 'h3', 'h4'],
      callbacks: { onChange: (contents) => { form.sections[index].text = contents } },
    })
  })
})

onBeforeUnmount(() => {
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

function submit() {
  form.tags = tagItems.value.join(', ')
  form.put(props.updateUrl, { preserveScroll: true, forceFormData: true })
}
</script>

<template>
  <Head :title="`Edit news #${newsId}`" />
  <div class="news-edit-page">
    <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
      <div><h2 class="mb-2 text-body-emphasis">Edit news</h2><h5 class="text-body-tertiary fw-semibold mb-0">Story #{{ newsId }} Â· media files are preserved while you edit the text and story details.</h5></div>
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
        <div class="col-md-4"><label class="form-label">News type</label><select v-model="form.news_type" class="form-select" name="news_type"><option v-for="type in newsTypes" :key="type.news_type_id" :value="Number(type.news_type_id)">{{ type.type_name }}{{ !type.type_status ? ' (inactive)' : '' }}</option></select><div v-if="form.errors.news_type" class="invalid-feedback d-block">{{ form.errors.news_type }}</div></div>
        <div class="col-md-4"><label class="form-label">News caption</label><input v-model="form.headline_tag" class="form-control" name="headline_tag" maxlength="100"></div>
        <div class="col-12"><label class="form-label">Heading <span class="text-danger">*</span></label><input v-model="form.news_headline" class="form-control" name="news_headline" maxlength="250" required><div v-if="form.errors.news_headline" class="invalid-feedback d-block">{{ form.errors.news_headline }}</div></div>
        <div class="col-12"><label class="form-label">Sub heading</label><input v-model="form.news_sub_headline" class="form-control" name="news_sub_headline" maxlength="400"></div>
        <div class="col-12"><label class="form-label">Brief</label><textarea v-model="form.news_details_brief" class="form-control" name="news_details_brief" maxlength="400" rows="3"></textarea></div>
      </div></div></div>

      <div class="card mb-3"><div class="card-header"><h4 class="card-title mb-0">News details</h4></div><div class="card-body"><div v-for="(section, index) in form.sections" :key="section.section_no" class="news-section-card">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3"><h5 class="mb-0">Para {{ index + 1 }}</h5><span v-if="section.media_type === 1" class="badge badge-phoenix badge-phoenix-info">Image section</span><span v-else-if="section.media_type === 2" class="badge badge-phoenix badge-phoenix-primary">Video section</span><span v-else class="badge badge-phoenix badge-phoenix-secondary">Text section</span></div>
        <div v-if="section.media_type === 1" class="mb-3">
          <img class="news-edit-media-preview d-block mb-2" :src="section.media_url" alt="Current news image">
          <label class="form-label">Replace image</label>
          <input class="form-control" type="file" accept="image/jpeg,image/png,image/webp,image/gif" @change="section.image = $event.target.files?.[0] || null">
          <div class="form-text">{{ section.image ? `Selected: ${section.image.name}` : 'Choose a new image to replace the current one. Leave empty to keep it.' }}</div>
          <div v-if="form.errors[`sections.${index}.image`]" class="invalid-feedback d-block">{{ form.errors[`sections.${index}.image`] }}</div>
        </div>
        <div v-else-if="section.video_link" class="mb-3"><a :href="section.video_link" target="_blank" rel="noopener">{{ section.video_link }}</a><div class="form-text">Existing video link is retained.</div></div>
        <div v-if="section.media_type !== 0" class="mb-3"><label class="form-label">Media caption</label><input v-model="section.caption" class="form-control" maxlength="300"></div>
        <label class="form-label">Section text</label>
        <textarea class="form-control news-edit-summernote" :aria-label="`News section ${index + 1} text`" :value="section.text"></textarea>
        <div v-if="form.errors[`sections.${index}.text`]" class="invalid-feedback d-block">{{ form.errors[`sections.${index}.text`] }}</div>
      </div><div v-if="form.errors.sections" class="invalid-feedback d-block">{{ form.errors.sections }}</div></div></div>

      <div class="card mb-3"><div class="card-header"><h4 class="card-title mb-0">Tags</h4></div><div class="card-body"><label class="form-label">Tags</label><div class="news-tag-input form-control d-flex flex-wrap align-items-center gap-1" @click="$refs.tagInput.focus()"><span v-for="(tag, index) in tagItems" :key="`${tag}-${index}`" class="news-tag-chip">{{ tag }}<button type="button" :aria-label="`Remove ${tag}`" @click.stop="removeTag(index)">Ã—</button></span><input ref="tagInput" v-model="tagDraft" class="news-tag-draft" maxlength="250" placeholder="Type a tag and press Enter" :disabled="tagItems.length >= 20" @keydown="handleTagKeydown"></div><div class="form-text">Press Enter or comma to add a tag. Up to 20 tags, 250 characters each.</div></div></div>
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
        <input v-model="form.reporter_name" class="form-control" name="reporter_name" maxlength="1000" placeholder="Type a name">
        <div class="form-text">Not in the list? Type the name here. Separate several names with commas. If a different person has the same name as someone in the list, add a detail, e.g. "Rahim (Sylhet)".</div>
        <div v-if="form.errors.reporter_name" class="invalid-feedback d-block">{{ form.errors.reporter_name }}</div>
      </div></div>
      <div class="card mb-3"><div class="card-header"><h4 class="card-title mb-0">News source</h4></div><div class="card-body row g-3"><div class="col-md-6"><label class="form-label">Source</label><input v-model="form.news_source" class="form-control" name="news_source" maxlength="150"></div><div class="col-md-6"><label class="form-label">Source link</label><input v-model="form.news_source_link" class="form-control" name="news_source_link" type="url" maxlength="500"><div v-if="form.errors.news_source_link" class="invalid-feedback d-block">{{ form.errors.news_source_link }}</div></div></div></div>
      <div class="card mb-4"><div class="card-header"><h4 class="card-title mb-0">SEO</h4></div><div class="card-body row g-3"><div class="col-12"><label class="form-label">SEO title</label><input v-model="form.seo_title" class="form-control" name="seo_title" maxlength="250"></div><div class="col-12"><label class="form-label">SEO keywords</label><input v-model="form.seo_keyword" class="form-control" name="seo_keyword" maxlength="350"></div><div class="col-12"><label class="form-label">SEO description</label><textarea v-model="form.seo_description" class="form-control" name="seo_description" maxlength="400" rows="3"></textarea></div></div></div>

      <div class="d-grid d-sm-flex justify-content-sm-end gap-2 mb-4"><Link class="btn btn-phoenix-secondary" :href="managementUrl">Cancel</Link><button class="btn btn-primary" type="submit" :disabled="form.processing"><span v-if="form.processing" class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span>Save changes</button></div>
    </form>
  </div>
</template>

<style scoped>
.news-section-card { border: 1px solid var(--phoenix-border-color); border-radius: .5rem; padding: 1rem; margin-bottom: 1rem; }
.news-section-card:last-child { margin-bottom: 0; }
@media (max-width: 575.98px) { .news-section-card { padding: .75rem; } }
.news-edit-media-preview { max-width: min(100%, 24rem); max-height: 16rem; object-fit: contain; border-radius: .4rem; background: var(--phoenix-secondary-bg); }
.news-tag-input { min-height: 2.75rem; height: auto; cursor: text; }
.news-tag-chip { display: inline-flex; align-items: center; gap: .3rem; padding: .15rem .4rem .15rem .6rem; border-radius: .3rem; background: var(--phoenix-primary-bg-subtle); color: var(--phoenix-emphasis-color); font-size: .8rem; }
.news-tag-chip button { border: 0; padding: 0; background: transparent; color: var(--phoenix-secondary-color); line-height: 1; cursor: pointer; }
.news-tag-draft { flex: 1 1 10rem; min-width: 8rem; border: 0; outline: 0; padding: .2rem; background: transparent; color: var(--phoenix-body-color); }
</style>
