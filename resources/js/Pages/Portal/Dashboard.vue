<script setup>
import { onMounted } from 'vue'
import { Link } from '@inertiajs/vue3'

const props = defineProps({
  stats: { type: Object, required: true },
  recentNews: { type: Array, default: () => [] },
  links: { type: Object, required: true },
})

onMounted(() => {
  const root = document.getElementById('portal-inertia')
  const moveIntoShell = () => {
    const content = document.querySelector('#app .content')
    if (!root || !content) return false
    content.appendChild(root)
    return true
  }
  if (moveIntoShell()) return
  window.portalWhenReady?.(moveIntoShell)
})

function statusTone(status) {
  return ({ 0: 'secondary', 1: 'success', 2: 'primary', 3: 'danger', 5: 'info', 6: 'warning', 7: 'secondary' })[Number(status)] || 'secondary'
}
</script>

<template>
  <main class="portal-dashboard-page">
    <header class="dashboard-heading">
      <div>
        <div class="text-primary fw-bold fs-9 text-uppercase mb-1">Portal overview</div>
        <h1 class="mb-1">Dashboard</h1>
        <p class="text-body-secondary mb-0">Your newsroom activity and content at a glance.</p>
      </div>
      <Link :href="links.createNews" class="btn btn-primary d-inline-flex align-items-center gap-2">
        <span class="fas fa-plus" aria-hidden="true"></span><span>Create news</span>
      </Link>
    </header>

    <section class="dashboard-metrics" aria-label="Portal statistics">
      <article class="card dashboard-metric">
        <div class="dashboard-metric-icon metric-blue"><span class="fas fa-newspaper" aria-hidden="true"></span></div>
        <div><div class="text-body-secondary fs-9">Total news</div><div class="dashboard-metric-value">{{ stats.totalNews.toLocaleString() }}</div></div>
        <Link v-if="links.news" :href="links.news" class="dashboard-metric-link" aria-label="Open news management"><span class="fas fa-arrow-up-right-from-square"></span></Link>
      </article>
      <article class="card dashboard-metric">
        <div class="dashboard-metric-icon metric-green"><span class="fas fa-circle-check" aria-hidden="true"></span></div>
        <div><div class="text-body-secondary fs-9">Published</div><div class="dashboard-metric-value">{{ stats.publishedNews.toLocaleString() }}</div></div>
        <span class="dashboard-metric-note">Live stories</span>
      </article>
      <article class="card dashboard-metric">
        <div class="dashboard-metric-icon metric-amber"><span class="fas fa-file-lines" aria-hidden="true"></span></div>
        <div><div class="text-body-secondary fs-9">Drafts</div><div class="dashboard-metric-value">{{ stats.draftNews.toLocaleString() }}</div></div>
        <span class="dashboard-metric-note">In progress</span>
      </article>
      <article class="card dashboard-metric">
        <div class="dashboard-metric-icon metric-violet"><span class="fas fa-users" aria-hidden="true"></span></div>
        <div><div class="text-body-secondary fs-9">Newsroom staff</div><div class="dashboard-metric-value">{{ stats.staff.toLocaleString() }}</div></div>
        <Link v-if="links.users" :href="links.users" class="dashboard-metric-link" aria-label="Open user management"><span class="fas fa-arrow-up-right-from-square"></span></Link>
      </article>
    </section>

    <section class="dashboard-lower-grid">
      <article class="card dashboard-panel dashboard-recent">
        <div class="card-header bg-body d-flex justify-content-between align-items-center gap-3">
          <div><h2 class="h5 mb-1">Recent news</h2><p class="text-body-secondary fs-9 mb-0">Latest stories added to your portal</p></div>
          <Link v-if="links.news" :href="links.news" class="btn btn-sm btn-outline-primary">View all</Link>
        </div>
        <div v-if="recentNews.length" class="table-responsive">
          <table class="table table-hover align-middle mb-0 dashboard-news-table">
            <thead><tr><th>Story</th><th class="d-none d-md-table-cell">Category</th><th>Status</th><th class="d-none d-lg-table-cell text-end">Date</th></tr></thead>
            <tbody>
              <tr v-for="item in recentNews" :key="item.id">
                <td><div class="fw-semibold text-body-emphasis dashboard-story-title">{{ item.headline }}</div><div class="text-body-tertiary fs-10">#{{ item.id }}</div></td>
                <td class="d-none d-md-table-cell text-body-secondary">{{ item.category }}</td>
                <td><span class="badge" :class="`badge-phoenix-${statusTone(item.status)}`">{{ item.statusLabel }}</span></td>
                <td class="d-none d-lg-table-cell text-end text-body-tertiary fs-9 text-nowrap">{{ item.publishedAt }}</td>
              </tr>
            </tbody>
          </table>
        </div>
        <div v-else class="dashboard-empty"><div class="dashboard-empty-icon"><span class="fas fa-newspaper"></span></div><h3 class="h6 mb-1">No news yet</h3><p class="text-body-secondary fs-9 mb-3">Start by adding the first story to your portal.</p><Link :href="links.createNews" class="btn btn-sm btn-primary">Create news</Link></div>
      </article>

      <aside class="dashboard-side-panels">
        <article v-if="links.requests" class="card dashboard-panel review-panel">
          <div class="card-body">
            <div class="d-flex justify-content-between align-items-start gap-3"><div><div class="text-body-secondary fs-9">Editorial queue</div><h2 class="h5 mb-1">News requests</h2></div><div class="dashboard-metric-icon metric-amber"><span class="fas fa-inbox"></span></div></div>
            <div class="review-count">{{ stats.pendingRequests.toLocaleString() }}</div>
            <p class="text-body-secondary fs-9 mb-3">Stories waiting for review</p>
            <Link :href="links.requests" class="btn btn-sm btn-outline-primary w-100">Review requests <span class="fas fa-arrow-right ms-2"></span></Link>
          </div>
        </article>
        <article class="card dashboard-panel">
          <div class="card-header bg-body"><h2 class="h5 mb-0">Portal activity</h2></div>
          <div class="card-body py-2">
            <div class="activity-row"><span class="dashboard-activity-icon metric-blue"><span class="fas fa-eye"></span></span><span class="flex-grow-1">Visitors today</span><strong>{{ stats.visitorsToday.toLocaleString() }}</strong></div>
            <div class="activity-row"><span class="dashboard-activity-icon metric-green"><span class="fas fa-book-open"></span></span><span class="flex-grow-1">News reads</span><strong>{{ stats.readers.toLocaleString() }}</strong></div>
            <div class="activity-row"><span class="dashboard-activity-icon metric-violet"><span class="fas fa-layer-group"></span></span><span class="flex-grow-1">Active categories</span><strong>{{ stats.categories.toLocaleString() }}</strong></div>
          </div>
        </article>
      </aside>
    </section>
  </main>
</template>

<style scoped>
.portal-dashboard-page { padding: 1.5rem clamp(1rem, 2.2vw, 2rem) 2rem; color: var(--phoenix-body-color, #31374a); }
.dashboard-heading { display:flex; justify-content:space-between; align-items:center; gap:1rem; margin:0 0 1.35rem; }
.dashboard-heading h1 { color:var(--phoenix-emphasis-color, #222834); font-size:clamp(1.55rem,2.4vw,2rem); font-weight:800; }
.dashboard-metrics { display:grid; grid-template-columns:repeat(4,minmax(0,1fr)); gap:1rem; margin-bottom:1.1rem; }
.dashboard-metric { min-width:0; min-height:112px; border:1px solid var(--phoenix-border-color,#e3e6ed); border-radius:.75rem; padding:1.1rem; display:flex; align-items:center; gap:.85rem; position:relative; box-shadow:0 2px 8px rgba(42,51,66,.035); }
.dashboard-metric-icon { width:2.65rem;height:2.65rem;flex:none;display:grid;place-items:center;border-radius:.75rem;font-size:1.05rem; }
.metric-blue { color:#3874ff;background:#e8efff; }.metric-green { color:#16875b;background:#e5f7ef; }.metric-amber { color:#b96a05;background:#fff2dd; }.metric-violet { color:#7956c8;background:#f0eaff; }
.dashboard-metric-value { font-size:1.55rem; line-height:1.2; font-weight:800; color:var(--phoenix-emphasis-color,#222834); }
.dashboard-metric-link { margin-left:auto; align-self:flex-start; color:var(--phoenix-tertiary-color,#8a94a6); font-size:.8rem; }.dashboard-metric-link:hover { color:var(--phoenix-primary,#3874ff); }
.dashboard-metric-note { margin-left:auto; align-self:flex-end; color:var(--phoenix-tertiary-color,#8a94a6); font-size:.72rem; }
.dashboard-lower-grid { display:grid; grid-template-columns:minmax(0,1.8fr) minmax(260px,.9fr); gap:1rem; align-items:start; }
.dashboard-panel { border:1px solid var(--phoenix-border-color,#e3e6ed); border-radius:.75rem; box-shadow:0 2px 8px rgba(42,51,66,.035); overflow:hidden; }
.dashboard-panel .card-header { padding:1rem 1.15rem; border-bottom:1px solid var(--phoenix-border-color,#e3e6ed); }
.dashboard-news-table { min-width:560px; font-size:.82rem; }.dashboard-news-table th { padding:.75rem 1rem; color:var(--phoenix-tertiary-color,#8a94a6); font-size:.68rem; letter-spacing:.045em; text-transform:uppercase; white-space:nowrap; }.dashboard-news-table td { padding:.8rem 1rem; }.dashboard-story-title { max-width:420px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
.dashboard-side-panels { display:grid; gap:1rem; }.review-panel .card-body { padding:1.1rem; }.review-count { margin-top:.9rem; font-size:2rem; font-weight:800; line-height:1.15; color:var(--phoenix-emphasis-color,#222834); }
.activity-row { display:flex; align-items:center; gap:.7rem; padding:.75rem 0; border-bottom:1px solid var(--phoenix-border-color,#e3e6ed); font-size:.82rem; }.activity-row:last-child { border:0; }.activity-row strong { color:var(--phoenix-emphasis-color,#222834); }.dashboard-activity-icon { width:2rem;height:2rem;flex:none;display:grid;place-items:center;border-radius:.6rem;font-size:.8rem; }
.dashboard-empty { display:flex;flex-direction:column;align-items:center;text-align:center;padding:3rem 1rem; }.dashboard-empty-icon { width:3rem;height:3rem;display:grid;place-items:center;border-radius:50%;background:#eef2f8;color:#667085;font-size:1.2rem;margin-bottom:.8rem; }
@media(max-width:1100px) { .dashboard-metrics { grid-template-columns:repeat(2,minmax(0,1fr)); }.dashboard-lower-grid { grid-template-columns:minmax(0,1fr); }.dashboard-side-panels { grid-template-columns:repeat(2,minmax(0,1fr)); } }
@media(max-width:600px) { .portal-dashboard-page { padding:1rem .75rem 1.5rem; }.dashboard-heading { align-items:flex-start; }.dashboard-heading .btn { white-space:nowrap; padding:.55rem .7rem; font-size:.78rem; }.dashboard-metrics { gap:.65rem; }.dashboard-metric { padding:.8rem; min-height:94px; gap:.6rem; }.dashboard-metric-icon { width:2.2rem;height:2.2rem; }.dashboard-metric-value { font-size:1.3rem; }.dashboard-metric-note { display:none; }.dashboard-side-panels { grid-template-columns:minmax(0,1fr); } }
</style>
