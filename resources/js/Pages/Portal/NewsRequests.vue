<script setup>
import { Link, router, usePage } from '@inertiajs/vue3'
import { onMounted, ref } from 'vue'
import Icon from '../../Components/Icon.vue'

defineProps({ requests: { type: Object, required: true } })

const page = usePage()
const busyRequestId = ref(null)

onMounted(() => {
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
})

function review(item, decision) {
  const approve = decision === 'approve'
  const message = approve
    ? `Approve and publish “${item.news_headline}”?`
    : `Reject “${item.news_headline}”? It will remain a draft.`
  if (!window.confirm(message)) return

  busyRequestId.value = item.request_id
  router.post(approve ? item.approve_url : item.reject_url, {}, {
    preserveScroll: true,
    onFinish: () => { busyRequestId.value = null },
  })
}

function submittedAt(value) {
  if (!value) return '—'
  return String(value).replace('T', ' ').slice(0, 16)
}
</script>

<template>
  <div class="news-requests-page">
    <div class="mb-4">
      <h2 class="mb-2 text-body-emphasis">News Request</h2>
      <p class="mb-0 text-body-tertiary">Review stories submitted by reporters and opinion writers.</p>
    </div>

    <div v-if="page.props.flash?.success" class="alert alert-subtle-success" role="status">{{ page.props.flash.success }}</div>
    <div v-if="Object.keys(page.props.errors || {}).length" class="alert alert-subtle-danger" role="alert">
      <div v-for="(message, field) in page.props.errors" :key="field">{{ message }}</div>
    </div>

    <div class="mx-n4 px-4 mx-lg-n6 px-lg-6 bg-body-emphasis border-top border-bottom border-translucent position-relative top-1">
      <div class="table-responsive scrollbar mx-n1 px-1">
        <table class="table fs-9 mb-0 request-table">
          <thead>
            <tr>
              <th class="ps-3">Story</th>
              <th class="d-none d-lg-table-cell">Submitted by</th>
              <th class="d-none d-md-table-cell">Category</th>
              <th class="d-none d-xl-table-cell">Requested</th>
              <th class="text-end pe-3">Review</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="item in requests.data" :key="item.request_id">
              <td class="request-story ps-3">
                <div class="d-flex align-items-center gap-3">
                  <img v-if="item.cover_url" class="request-cover" :src="item.cover_url" alt="" loading="lazy">
                  <div v-else class="request-cover request-cover-empty"><Icon name="file" :size="18" /></div>
                  <div class="min-w-0">
                    <div class="fw-bold fs-8">{{ item.news_headline }}</div>
                    <div v-if="item.news_sub_headline || item.news_details_brief" class="text-body-tertiary request-brief">{{ item.news_sub_headline || item.news_details_brief }}</div>
                    <div class="request-meta text-body-tertiary fs-10">
                      <span>#{{ item.news_id }}</span>
                      <span>{{ item.submitter_name || item.news_reporter || 'Reporter' }} · {{ item.submitter_role }}</span>
                      <span class="d-md-none">{{ item.category_name || 'Uncategorized' }}</span>
                      <span class="d-xl-none">{{ submittedAt(item.submitted_at) }}</span>
                    </div>
                  </div>
                </div>
              </td>
              <td class="d-none d-lg-table-cell">{{ item.submitter_name || '—' }}<div class="text-body-tertiary">{{ item.submitter_role }}</div></td>
              <td class="d-none d-md-table-cell">{{ item.category_name || 'Uncategorized' }}</td>
              <td class="d-none d-xl-table-cell text-nowrap">{{ submittedAt(item.submitted_at) }}</td>
              <td class="text-end pe-3">
                <div class="request-actions">
                  <button class="btn btn-phoenix-success" type="button" :disabled="busyRequestId === item.request_id" title="Approve and publish" aria-label="Approve and publish" @click="review(item, 'approve')"><Icon name="check" :size="14" /></button>
                  <button class="btn btn-phoenix-danger" type="button" :disabled="busyRequestId === item.request_id" title="Reject request" aria-label="Reject request" @click="review(item, 'reject')"><Icon name="x" :size="14" /></button>
                </div>
              </td>
            </tr>
            <tr v-if="requests.data.length === 0"><td colspan="5" class="text-center text-body-tertiary py-5">No news requests are waiting for review.</td></tr>
          </tbody>
        </table>
      </div>

      <div class="d-flex flex-column flex-sm-row justify-content-between align-items-center gap-2 py-3">
        <div class="text-body-tertiary fs-9">
          <template v-if="requests.total">{{ requests.from }} to {{ requests.to }} of {{ requests.total }} requests</template>
          <template v-else>0 requests</template>
        </div>
        <nav v-if="requests.last_page > 1" aria-label="News request pages">
          <ul class="pagination mb-0 justify-content-center">
            <li v-for="(link, index) in requests.links" :key="index" class="page-item" :class="{ active: link.active, disabled: !link.url }">
              <Link class="page-link" :href="link.url || '#'" preserve-scroll><span v-html="link.label"></span></Link>
            </li>
          </ul>
        </nav>
      </div>
    </div>
  </div>
</template>

<style scoped>
.request-table th { padding: .65rem .75rem; white-space: nowrap; font-size: .75rem; letter-spacing: .04em; text-transform: uppercase; color: var(--phoenix-tertiary-color); border-bottom-width: 1px; }
.request-table td { padding: .8rem .75rem; vertical-align: middle; line-height: 1.35; }
.request-story { width: 100%; max-width: 0; min-width: 15rem; }
.request-cover { width: 3.5rem; height: 2.75rem; flex: 0 0 3.5rem; border-radius: .4rem; object-fit: cover; background: var(--phoenix-secondary-bg); }
.request-cover-empty { display: grid; place-items: center; color: var(--phoenix-tertiary-color); }
.request-brief { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.request-meta { display: flex; flex-wrap: wrap; column-gap: .75rem; row-gap: .1rem; }
.request-actions { display: inline-flex; justify-content: flex-end; gap: .4rem; }
.request-actions .btn { width: 2rem; height: 2rem; padding: 0; display: inline-flex; align-items: center; justify-content: center; }
@media (max-width: 575.98px) { .request-story { min-width: 0; } .request-cover { width: 2.75rem; height: 2.25rem; flex-basis: 2.75rem; } }
</style>
