<script setup>
import { onMounted, watch } from 'vue'
import { useForm, usePage } from '@inertiajs/vue3'

const props = defineProps({ settings: { type: Object, required: true }, saveUrl: { type: String, required: true } })
const page = usePage()
const footerRows = (rows, initialCount) => {
  if (Array.isArray(rows) && rows.length) return rows.map((row) => ({ label: row?.label || '', url: row?.url || '' }))
  return Array.from({ length: initialCount }, () => ({ label: '', url: '' }))
}
const form = useForm({
  ...props.settings,
  news_scroll_mode: props.settings.news_scroll_mode || 'latest',
  news_scroll_limit: Number(props.settings.news_scroll_limit || 6),
  footer_sites: footerRows(props.settings.footer_sites, 10),
  footer_legal_links: footerRows(props.settings.footer_legal_links, 6),
  brand_logo: null,
  banner_logo: null,
  favicon: null,
  default_meta_image: null,
  footer_logo: null,
  footer_partner_logo: null,
  remove_brand_logo: false,
  remove_banner_logo: false,
  remove_favicon: false,
  remove_default_meta_image: false,
  remove_footer_logo: false,
  remove_footer_partner_logo: false,
  header_date_bn_enabled: Boolean(Number(props.settings.header_date_bn_enabled ?? 1)),
  header_date_en_enabled: Boolean(Number(props.settings.header_date_en_enabled ?? 1)),
})

function imageUrl(path) {
  return path ? `${window.portalAssetBase}/${String(path).replace(/^\/+/, '')}` : ''
}

function addFooterSite() {
  form.footer_sites.push({ label: '', url: '' })
}

function removeFooterSite(index) {
  form.footer_sites.splice(index, 1)
}

function addFooterLegalLink() {
  form.footer_legal_links.push({ label: '', url: '' })
}

function removeFooterLegalLink(index) {
  form.footer_legal_links.splice(index, 1)
}

watch(() => props.settings.favicon_path, (path) => {
  const link = document.querySelector('link[data-portal-favicon]')
  if (link) link.href = path ? imageUrl(path) : link.dataset.defaultHref
}, { immediate: true })

function save() {
  form.post(props.saveUrl, { forceFormData: true, preserveScroll: true })
}

onMounted(() => {
  const root = document.getElementById('portal-inertia')
  const content = document.querySelector('#app .content')
  if (root && content && root.parentElement !== content) content.appendChild(root)
})
</script>

<template>
  <div class="site-settings-module">
    <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
      <div><h2 class="mb-2 text-body-emphasis">Portal Info</h2><h5 class="text-body-tertiary fw-semibold mb-0">Manage the public identity and contact details for your news portal</h5></div>
      <button class="btn btn-primary" type="button" :disabled="form.processing" @click="save">{{ form.processing ? 'Saving…' : 'Save settings' }}</button>
    </div>
    <div v-if="page.props.flash?.success" class="alert alert-subtle-success" role="status">{{ page.props.flash.success }}</div>
    <div v-if="Object.keys(form.errors).length" class="alert alert-subtle-danger" role="alert"><div v-for="(message, field) in form.errors" :key="field">{{ message }}</div></div>

    <form @submit.prevent="save">
      <section class="card mb-3"><div class="card-header"><h4 class="card-title mb-0">Portal identity and header</h4></div><div class="card-body"><div class="row g-3">
        <div class="col-md-6"><label class="form-label">Portal name <span class="text-danger">*</span></label><input v-model="form.portal_name" class="form-control" maxlength="50" required><div v-if="form.errors.portal_name" class="invalid-feedback d-block">{{ form.errors.portal_name }}</div></div>
        <div class="col-md-6"><label class="form-label">Website URL</label><input v-model="form.portal_link" class="form-control" maxlength="250" placeholder="https://example.com"></div>
        <div class="col-md-6"><label class="form-label">Logo description (alt text)</label><input v-model="form.brand_logo_alt" class="form-control" maxlength="150"></div>
        <div class="col-md-6"><label class="form-label">Logo</label><div class="site-logo-upload-row"><input class="form-control" type="file" accept="image/jpeg,image/png,image/webp,image/gif" @input="form.brand_logo = $event.target.files[0] || null; form.remove_brand_logo = false"><img v-if="settings.brand_logo_path && !form.remove_brand_logo && !form.brand_logo" :src="imageUrl(settings.brand_logo_path)" class="site-logo-preview site-logo-preview--inline" alt="Current logo"></div><div v-if="settings.brand_logo_path" class="form-check mt-1"><input id="remove-brand-logo" v-model="form.remove_brand_logo" class="form-check-input" type="checkbox"><label class="form-check-label" for="remove-brand-logo">Remove current logo</label></div><div v-if="form.errors.brand_logo" class="invalid-feedback d-block">{{ form.errors.brand_logo }}</div></div>
        <div class="col-md-6"><label class="form-label">Banner logo</label><input class="form-control" type="file" accept="image/jpeg,image/png,image/webp,image/gif,image/bmp" @input="form.banner_logo = $event.target.files[0] || null; form.remove_banner_logo = false"><img v-if="settings.banner_logo_path && !form.remove_banner_logo && !form.banner_logo" :src="imageUrl(settings.banner_logo_path)" class="site-logo-preview mt-2" alt="Current banner logo"><div v-if="settings.banner_logo_path" class="form-check mt-2"><input id="remove-banner-logo" v-model="form.remove_banner_logo" class="form-check-input" type="checkbox"><label class="form-check-label" for="remove-banner-logo">Remove current banner logo</label></div><div v-if="form.errors.banner_logo" class="invalid-feedback d-block">{{ form.errors.banner_logo }}</div><div class="form-text">Shown as a placeholder while lazy-loaded news images load.</div></div>
        <div class="col-md-6"><label class="form-label">Favicon</label><input class="form-control" type="file" accept=".ico,image/png,image/jpeg,image/webp,image/gif,image/bmp" @input="form.favicon = $event.target.files[0] || null; form.remove_favicon = false"><img v-if="settings.favicon_path && !form.remove_favicon && !form.favicon" :src="imageUrl(settings.favicon_path)" class="site-favicon-preview mt-2" alt="Current favicon"><div v-if="settings.favicon_path" class="form-check mt-2"><input id="remove-favicon" v-model="form.remove_favicon" class="form-check-input" type="checkbox"><label class="form-check-label" for="remove-favicon">Remove current favicon</label></div><div v-if="form.errors.favicon" class="invalid-feedback d-block">{{ form.errors.favicon }}</div></div>
        <div class="col-md-6"><label class="form-label">Header slogan (Bangla)</label><input v-model="form.header_tagline_bn" class="form-control" maxlength="255"></div>
        <div class="col-md-6"><label class="form-label">Header slogan (English)</label><input v-model="form.header_tagline_en" class="form-control" maxlength="255"></div>
        <div class="col-md-6"><div class="form-label mb-2">Show date in header</div><div class="d-flex flex-wrap gap-4"><div class="form-check"><input id="show-date-bn" v-model="form.header_date_bn_enabled" class="form-check-input" type="checkbox"><label class="form-check-label" for="show-date-bn">Bangla date</label></div><div class="form-check"><input id="show-date-en" v-model="form.header_date_en_enabled" class="form-check-input" type="checkbox"><label class="form-check-label" for="show-date-en">English date</label></div></div></div>
        <div class="col-md-6 news-scroll-settings-field">
          <label class="form-label">News detail scrolling</label>
          <div class="news-scroll-settings-options">
            <label class="form-check form-check-inline"><input id="news-scroll-latest" v-model="form.news_scroll_mode" class="form-check-input" type="radio" value="latest"><span class="form-check-label">Latest news</span></label>
            <label class="form-check form-check-inline"><input id="news-scroll-category" v-model="form.news_scroll_mode" class="form-check-input" type="radio" value="category"><span class="form-check-label">Same category</span></label>
            <label class="news-scroll-limit-label" for="news-scroll-limit">Limit<input id="news-scroll-limit" v-model.number="form.news_scroll_limit" class="form-control form-control-sm" type="number" min="1" max="50" required></label>
          </div>
          <div v-if="form.errors.news_scroll_mode" class="invalid-feedback d-block">{{ form.errors.news_scroll_mode }}</div>
          <div v-if="form.errors.news_scroll_limit" class="invalid-feedback d-block">{{ form.errors.news_scroll_limit }}</div>
        </div>
      </div></div></section>

      <section class="card mb-3"><div class="card-header"><h4 class="card-title mb-0">Default category metadata</h4></div><div class="card-body"><div class="row g-3">
        <div class="col-md-6"><label class="form-label">Meta title</label><input v-model="form.web_title" class="form-control" maxlength="100"><div v-if="form.errors.web_title" class="invalid-feedback d-block">{{ form.errors.web_title }}</div></div>
        <div class="col-md-6"><label class="form-label">Meta keywords</label><input v-model="form.web_keyword" class="form-control" maxlength="255"><div v-if="form.errors.web_keyword" class="invalid-feedback d-block">{{ form.errors.web_keyword }}</div></div>
        <div class="col-md-6"><label class="form-label">Meta description</label><textarea v-model="form.web_description" class="form-control" rows="2" maxlength="500"></textarea><div v-if="form.errors.web_description" class="invalid-feedback d-block">{{ form.errors.web_description }}</div></div>
        <div class="col-md-6"><label class="form-label">Default meta image</label><input class="form-control" type="file" accept="image/jpeg,image/png,image/webp,image/gif,image/bmp" @input="form.default_meta_image = $event.target.files[0] || null; form.remove_default_meta_image = false"><img v-if="settings.default_meta_image_path && !form.remove_default_meta_image && !form.default_meta_image" :src="imageUrl(settings.default_meta_image_path)" class="site-logo-preview mt-2" alt="Current default meta image"><div v-if="settings.default_meta_image_path" class="form-check mt-2"><input id="remove-default-meta-image" v-model="form.remove_default_meta_image" class="form-check-input" type="checkbox"><label class="form-check-label" for="remove-default-meta-image">Remove default meta image</label></div><div v-if="form.errors.default_meta_image" class="invalid-feedback d-block">{{ form.errors.default_meta_image }}</div></div>
        <div class="col-12"><p class="form-text mb-0">These portal defaults are used whenever a category’s own meta field is blank.</p></div>
      </div></div></section>

      <section class="card mb-3"><div class="card-header"><h4 class="card-title mb-0">Social links</h4></div><div class="card-body"><div class="row g-3">
        <div class="col-md-6"><label class="form-label">Facebook</label><input v-model="form.portal_fb_link" class="form-control" type="url" placeholder="https://facebook.com/…"></div>
        <div class="col-md-6"><label class="form-label">X / Twitter</label><input v-model="form.portal_tw_link" class="form-control" type="url" placeholder="https://x.com/…"></div>
        <div class="col-md-6"><label class="form-label">YouTube</label><input v-model="form.portal_yt_link" class="form-control" type="url" placeholder="https://youtube.com/…"></div>
        <div class="col-md-6"><label class="form-label">Instagram</label><input v-model="form.portal_ig_link" class="form-control" type="url" placeholder="https://instagram.com/…"></div>
        <div class="col-md-6"><label class="form-label">LinkedIn</label><input v-model="form.portal_linkedin_link" class="form-control" type="url" placeholder="https://linkedin.com/…"></div>
        <div class="col-md-6"><label class="form-label">TikTok</label><input v-model="form.portal_tiktok_link" class="form-control" type="url" placeholder="https://tiktok.com/@…"></div>
      </div></div></section>

      <section class="card mb-3"><div class="card-header"><h4 class="card-title mb-0">Footer content</h4></div><div class="card-body"><div class="row g-3">
        <div class="col-md-6"><label class="form-label">Footer logo</label><input class="form-control" type="file" accept="image/jpeg,image/png,image/webp,image/gif" @input="form.footer_logo = $event.target.files[0] || null; form.remove_footer_logo = false"><img v-if="settings.footer_logo_path && !form.remove_footer_logo" :src="imageUrl(settings.footer_logo_path)" class="site-logo-preview mt-2" alt="Current footer logo"><div v-if="settings.footer_logo_path" class="form-check mt-2"><input id="remove-footer-logo" v-model="form.remove_footer_logo" class="form-check-input" type="checkbox"><label class="form-check-label" for="remove-footer-logo">Remove current footer logo</label></div></div>
        <div class="col-md-6"><label class="form-label">Government registration number</label><input v-model="form.registration_no" class="form-control" maxlength="100"></div>
        <div class="col-md-6"><label class="form-label">Footer introduction (Bangla)</label><textarea v-model="form.footer_tagline_bn" class="form-control" rows="3" maxlength="5000"></textarea></div>
        <div class="col-md-6"><label class="form-label">Footer introduction (English)</label><textarea v-model="form.footer_tagline_en" class="form-control" rows="3" maxlength="5000"></textarea></div>
        <div class="col-md-6"><label class="form-label">Editor / team information (Bangla)</label><textarea v-model="form.editor_info_bn" class="form-control" rows="3" maxlength="5000" placeholder="সম্পাদক, উপ-সম্পাদক ইত্যাদি"></textarea></div>
        <div class="col-md-6"><label class="form-label">Editor / team information (English)</label><textarea v-model="form.editor_info_en" class="form-control" rows="3" maxlength="5000"></textarea></div>
        <div class="col-md-6"><label class="form-label">Social section heading</label><input v-model="form.footer_social_heading" class="form-control" maxlength="100" placeholder="অনুসরণ করুন"></div>
        <div class="col-md-6"><label class="form-label">App download heading</label><input v-model="form.footer_apps_heading" class="form-control" maxlength="100" placeholder="মোবাইল অ্যাপস ডাউনলোড করুন"></div>
        <div class="col-md-6"><label class="form-label">Google Play URL</label><input v-model="form.footer_google_play_url" class="form-control" type="url" placeholder="https://play.google.com/store/apps/…"></div>
        <div class="col-md-6"><label class="form-label">App Store URL</label><input v-model="form.footer_app_store_url" class="form-control" type="url" placeholder="https://apps.apple.com/app/…"></div>
        <div class="col-12"><hr class="my-2"><h5 class="mb-1">Related websites</h5><p class="form-text mb-0">These replace the older Family and Partner links when configured. Add or remove rows as needed.</p></div>
        <div v-for="(item, index) in form.footer_sites" :key="`footer-site-${index}`" class="col-12">
          <div class="row g-2 align-items-start">
            <div class="col-md-5"><label class="form-label">Website name</label><input v-model="item.label" class="form-control" maxlength="150" :aria-label="`Related website ${index + 1} name`"><div v-if="form.errors['footer_sites.' + index + '.label']" class="invalid-feedback d-block">{{ form.errors['footer_sites.' + index + '.label'] }}</div></div>
            <div class="col-md-5"><label class="form-label">Website URL</label><input v-model="item.url" class="form-control" type="url" maxlength="500" :aria-label="`Related website ${index + 1} URL`"><div v-if="form.errors['footer_sites.' + index + '.url']" class="invalid-feedback d-block">{{ form.errors['footer_sites.' + index + '.url'] }}</div></div>
            <div class="col-md-2 d-flex align-items-end"><button class="btn btn-outline-danger mt-md-4" type="button" @click="removeFooterSite(index)">Remove</button></div>
          </div>
        </div>
        <div class="col-12"><button class="btn btn-outline-primary btn-sm" type="button" @click="addFooterSite">Add related website</button></div>
        <div class="col-12"><hr class="my-2"><h5 class="mb-1">Footer legal links</h5><p class="form-text mb-0">When configured, these replace the legacy privacy, email, contact, and address links.</p></div>
        <div v-for="(item, index) in form.footer_legal_links" :key="`footer-legal-${index}`" class="col-12">
          <div class="row g-2 align-items-start">
            <div class="col-md-5"><label class="form-label">Link label</label><input v-model="item.label" class="form-control" maxlength="150" :aria-label="`Footer legal link ${index + 1} label`"><div v-if="form.errors['footer_legal_links.' + index + '.label']" class="invalid-feedback d-block">{{ form.errors['footer_legal_links.' + index + '.label'] }}</div></div>
            <div class="col-md-5"><label class="form-label">Link URL</label><input v-model="item.url" class="form-control" type="url" maxlength="500" :aria-label="`Footer legal link ${index + 1} URL`"><div v-if="form.errors['footer_legal_links.' + index + '.url']" class="invalid-feedback d-block">{{ form.errors['footer_legal_links.' + index + '.url'] }}</div></div>
            <div class="col-md-2 d-flex align-items-end"><button class="btn btn-outline-danger mt-md-4" type="button" @click="removeFooterLegalLink(index)">Remove</button></div>
          </div>
        </div>
        <div class="col-12"><button class="btn btn-outline-primary btn-sm" type="button" @click="addFooterLegalLink">Add legal link</button></div>
        <div class="col-md-6"><label class="form-label">Public email</label><input v-model="form.email" class="form-control" type="email" maxlength="100"></div>
        <div class="col-md-6"><label class="form-label">Public phone number(s)</label><input v-model="form.contact" class="form-control" maxlength="100"></div>
        <div class="col-md-6"><label class="form-label">Address (Bangla)</label><textarea v-model="form.address" class="form-control" rows="2" maxlength="100"></textarea></div>
        <div class="col-md-6"><label class="form-label">Address (English)</label><textarea v-model="form.address_en" class="form-control" rows="2" maxlength="255"></textarea></div>
        <div class="col-md-6"><label class="form-label">Family / About link</label><input v-model="form.footer_family_url" class="form-control" type="url" placeholder="https://example.com/about"></div>
        <div class="col-md-6"><label class="form-label">Privacy Policy link</label><input v-model="form.footer_privacy_url" class="form-control" type="url" placeholder="https://example.com/privacy"></div>
        <div class="col-md-6"><label class="form-label">Partner / developer name</label><input v-model="form.footer_partner_name" class="form-control" maxlength="150"></div>
        <div class="col-md-6"><label class="form-label">Partner website</label><input v-model="form.footer_partner_url" class="form-control" type="url" placeholder="https://example.com"></div>
        <div class="col-md-6"><label class="form-label">Partner logo</label><input class="form-control" type="file" accept="image/jpeg,image/png,image/webp,image/gif" @input="form.footer_partner_logo = $event.target.files[0] || null; form.remove_footer_partner_logo = false"><img v-if="settings.footer_partner_logo_path && !form.remove_footer_partner_logo" :src="imageUrl(settings.footer_partner_logo_path)" class="site-logo-preview mt-2" alt="Current partner logo"><div v-if="settings.footer_partner_logo_path" class="form-check mt-2"><input id="remove-partner-logo" v-model="form.remove_footer_partner_logo" class="form-check-input" type="checkbox"><label class="form-check-label" for="remove-partner-logo">Remove current partner logo</label></div></div>
        <div class="col-md-6"><label class="form-label">Builder / credit name</label><input v-model="form.footer_builder_name" class="form-control" maxlength="150"></div>
        <div class="col-md-6"><label class="form-label">Builder / credit link</label><input v-model="form.footer_builder_url" class="form-control" type="url" placeholder="https://example.com"></div>
        <div class="col-md-6"><label class="form-label">Copyright (Bangla)</label><input v-model="form.footer_copyright_bn" class="form-control" maxlength="255"></div>
        <div class="col-md-6"><label class="form-label">Copyright (English)</label><input v-model="form.footer_copyright_en" class="form-control" maxlength="255"></div>
      </div></div></section>
      <div class="d-flex justify-content-end mb-4"><button class="btn btn-primary" type="submit" :disabled="form.processing">{{ form.processing ? 'Saving…' : 'Save settings' }}</button></div>
    </form>
  </div>
</template>

<style scoped>
.site-settings-module { width: 100%; }
.site-settings-module .card-header { padding: .75rem 1rem; }
.site-settings-module .card-body { padding: 1rem; }
.site-settings-module .row.g-3 { --bs-gutter-y: .6rem; }
.site-settings-module .form-label { margin-bottom: .3rem; }
.site-logo-upload-row { display: flex; align-items: center; gap: .5rem; min-width: 0; }
.site-logo-upload-row .form-control { flex: 1 1 auto; min-width: 0; }
.site-logo-preview--inline { flex: 0 0 auto; width: 3.25rem; height: 3.25rem; margin: 0; padding: .2rem; }
.news-scroll-settings-options { display: flex; flex-wrap: wrap; gap: .75rem 1.5rem; }
.news-scroll-settings-options .form-check { margin: 0; }
.news-scroll-settings-field { padding-top: .1rem; }
.news-scroll-limit-label { display: inline-flex; align-items: center; gap: .4rem; margin: 0; color: var(--phoenix-secondary-color); font-size: .85rem; }
.news-scroll-limit-label .form-control { width: 4.5rem; }
.site-logo-preview { display: block; max-width: 13rem; max-height: 6rem; object-fit: contain; border: 1px solid var(--phoenix-border-color); border-radius: .375rem; padding: .4rem; }
.site-favicon-preview { display: block; width: 3rem; height: 3rem; object-fit: contain; border: 1px solid var(--phoenix-border-color); border-radius: .375rem; padding: .25rem; }
</style>
