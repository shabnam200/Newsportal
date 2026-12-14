<script setup>
import { useForm, usePage } from '@inertiajs/vue3'
import { onMounted, ref, watch } from 'vue'

const props = defineProps({
  profile: { type: Object, required: true },
  imageUrl: { type: String, default: null },
  imageAvailable: { type: Boolean, default: false },
  isStaff: { type: Boolean, default: false },
  saveUrl: { type: String, required: true },
})
const page = usePage()
const form = useForm({
  ...props.profile,
  current_password: '',
  new_password: '',
  new_password_confirmation: '',
  image: null,
  clear_image: false,
})
const imagePreview = ref(props.imageUrl)

watch(() => props.imageUrl, (url) => { imagePreview.value = url })

function save() {
  form.transform((data) => ({ ...data, _method: 'put' })).post(props.saveUrl, {
    forceFormData: true,
    preserveScroll: true,
    onSuccess: () => form.reset('current_password', 'new_password', 'new_password_confirmation', 'image', 'clear_image'),
  })
}

function selectImage(event) {
  const file = event.target.files?.[0] || null
  form.image = file
  form.clear_image = false
  if (file) imagePreview.value = URL.createObjectURL(file)
}

function clearImage() {
  form.image = null
  form.clear_image = true
  imagePreview.value = null
}

onMounted(() => {
  const root = document.getElementById('portal-inertia')
  const content = document.querySelector('#app .content')
  if (root && content && root.parentElement !== content) content.appendChild(root)
})
</script>

<template>
  <div class="portal-profile-page">
    <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
      <div><h2 class="mb-1 text-body-emphasis">Profile</h2><p class="text-body-tertiary mb-0">Edit your account details and sign-in information.</p></div>
      <button class="btn btn-primary" type="button" :disabled="form.processing" @click="save">{{ form.processing ? 'Saving…' : 'Save profile' }}</button>
    </div>
    <div v-if="page.props.flash?.success" class="alert alert-subtle-success py-2" role="status">{{ page.props.flash.success }}</div>

    <form class="card" @submit.prevent="save">
      <div class="card-body">
        <div class="row g-3">
          <div class="col-12">
            <label class="form-label" for="profile-image">Profile photo</label>
            <div class="d-flex align-items-center gap-3 flex-wrap">
              <img v-if="imagePreview" :src="imagePreview" class="profile-photo-preview" alt="Profile photo preview">
              <div v-else class="profile-photo-preview profile-photo-placeholder" aria-hidden="true"><span class="fa-solid fa-user"></span></div>
              <div>
                <input id="profile-image" class="form-control" type="file" accept="image/jpeg,image/png,image/webp,image/gif" @change="selectImage">
                <div v-if="form.errors.image" class="invalid-feedback d-block">{{ form.errors.image }}</div>
                <div v-if="!imageAvailable" class="form-text">Image storage is not ready for this portal yet.</div>
                <button v-if="imagePreview" class="btn btn-sm btn-phoenix-danger mt-2" type="button" @click="clearImage">Remove photo</button>
              </div>
            </div>
          </div>
          <template v-if="isStaff">
            <div class="col-md-6"><label class="form-label" for="profile-name">Name</label><input id="profile-name" v-model="form.name" class="form-control" maxlength="150" required><div v-if="form.errors.name" class="invalid-feedback d-block">{{ form.errors.name }}</div></div>
            <div class="col-md-6"><label class="form-label" for="profile-email">Email</label><input id="profile-email" v-model="form.email" class="form-control" type="email" maxlength="100"><div v-if="form.errors.email" class="invalid-feedback d-block">{{ form.errors.email }}</div></div>
            <div class="col-md-6"><label class="form-label" for="profile-mobile">Mobile number / login ID</label><input id="profile-mobile" v-model="form.mobile" class="form-control" type="tel" required><div v-if="form.errors.mobile" class="invalid-feedback d-block">{{ form.errors.mobile }}</div></div>
          </template>
          <template v-else>
            <div class="col-md-6"><label class="form-label" for="profile-portal-name">Portal name</label><input id="profile-portal-name" v-model="form.portal_name" class="form-control" maxlength="100" required><div v-if="form.errors.portal_name" class="invalid-feedback d-block">{{ form.errors.portal_name }}</div></div>
            <div class="col-md-6"><label class="form-label" for="profile-reg-no">Portal reg. no.</label><input id="profile-reg-no" v-model="form.portal_reg_no" class="form-control" maxlength="100"><div v-if="form.errors.portal_reg_no" class="invalid-feedback d-block">{{ form.errors.portal_reg_no }}</div></div>
            <div class="col-md-6"><label class="form-label" for="profile-editor-name">Editor name</label><input id="profile-editor-name" v-model="form.editor_name" class="form-control" maxlength="100"><div v-if="form.errors.editor_name" class="invalid-feedback d-block">{{ form.errors.editor_name }}</div></div>
            <div class="col-md-6"><label class="form-label" for="profile-editor-email">Editor email</label><input id="profile-editor-email" v-model="form.editor_email" class="form-control" type="email" maxlength="150"><div v-if="form.errors.editor_email" class="invalid-feedback d-block">{{ form.errors.editor_email }}</div></div>
            <div class="col-md-6"><label class="form-label" for="profile-editor-mobile">Mobile number / login ID</label><input id="profile-editor-mobile" v-model="form.editor_mobile" class="form-control" type="tel" required><div v-if="form.errors.editor_mobile" class="invalid-feedback d-block">{{ form.errors.editor_mobile }}</div></div>
          </template>

          <div class="col-12"><hr class="my-1"><h5 class="mb-0">Change password <span class="text-body-tertiary fw-normal">(optional)</span></h5></div>
          <div class="col-md-4"><label class="form-label" for="current-password">Current password</label><input id="current-password" v-model="form.current_password" class="form-control" type="password" autocomplete="current-password"><div v-if="form.errors.current_password" class="invalid-feedback d-block">{{ form.errors.current_password }}</div></div>
          <div class="col-md-4"><label class="form-label" for="new-password">New password</label><input id="new-password" v-model="form.new_password" class="form-control" type="password" minlength="6" autocomplete="new-password"><div v-if="form.errors.new_password" class="invalid-feedback d-block">{{ form.errors.new_password }}</div></div>
          <div class="col-md-4"><label class="form-label" for="new-password-confirmation">Confirm new password</label><input id="new-password-confirmation" v-model="form.new_password_confirmation" class="form-control" type="password" minlength="6" autocomplete="new-password"></div>
        </div>
        <div v-if="Object.keys(form.errors).length" class="alert alert-subtle-danger mt-3 mb-0" role="alert">Please review the fields marked above.</div>
      </div>
      <div class="card-footer d-flex justify-content-end"><button class="btn btn-primary" type="submit" :disabled="form.processing">{{ form.processing ? 'Saving…' : 'Save profile' }}</button></div>
    </form>
  </div>
</template>

<style scoped>
.profile-photo-preview { width: 5rem; height: 5rem; border-radius: 50%; object-fit: cover; border: 1px solid var(--phoenix-border-color); }
.profile-photo-placeholder { display: inline-flex; align-items: center; justify-content: center; color: var(--phoenix-tertiary-color); background: var(--phoenix-secondary-bg); font-size: 1.5rem; }
</style>
