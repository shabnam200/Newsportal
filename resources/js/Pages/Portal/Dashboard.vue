<script setup>
import { computed, onMounted } from 'vue'
import { Link } from '@inertiajs/vue3'

const props = defineProps({
  stats: { type: Object, required: true },
  recentNews: { type: Array, default: () => [] },
  links: { type: Object, required: true },
  charts: { type: Object, default: () => ({ posts: [], visitors: [], categories: [], statuses: [] }) },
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

// ---------- Graphs (plain SVG, no extra package) ----------
const CW = 640, CH = 220, PL = 36, PR = 12, PT = 14, PB = 28
const palette = ['#3874ff', '#16875b', '#b96a05', '#7956c8', '#d9534f', '#0097a7']

function niceMax(v) {
  if (v <= 4) return 4
  const pow = Math.pow(10, Math.floor(Math.log10(v)))
  const n = v / pow
  const step = n <= 1 ? 1 : n <= 2 ? 2 : n <= 5 ? 5 : 10
  return step * pow
}

function frame(series) {
  const max = niceMax(Math.max(0, ...series.map((d) => d.count)))
  const innerW = CW - PL - PR
  const innerH = CH - PT - PB
  const ticks = [0, 1, 2, 3, 4].map((i) => ({ y: PT + innerH - (innerH * i) / 4, label: Math.round((max * i) / 4) }))
  return { max, innerW, innerH, ticks }
}

const postsChart = computed(() => {
  const series = props.charts?.posts || []
  const f = frame(series)
  const n = Math.max(series.length - 1, 1)
  const pts = series.map((d, i) => ({ x: PL + (f.innerW * i) / n, y: PT + f.innerH - (f.innerH * d.count) / f.max, ...d }))
  const line = pts.map((p, i) => `${i ? 'L' : 'M'}${p.x.toFixed(1)},${p.y.toFixed(1)}`).join(' ')
  const base = PT + f.innerH
  const area = pts.length ? `${line} L${pts[pts.length - 1].x.toFixed(1)},${base} L${pts[0].x.toFixed(1)},${base} Z` : ''
  return { pts, line, area, ticks: f.ticks, total: series.reduce((a, d) => a + d.count, 0) }
})

const visitorsChart = computed(() => {
  const series = props.charts?.visitors || []
  const f = frame(series)
  const slot = f.innerW / Math.max(series.length, 1)
  const bw = Math.min(slot * 0.62, 26)
  const bars = series.map((d, i) => {
    const h = (f.innerH * d.count) / f.max
    return { x: PL + slot * i + (slot - bw) / 2, y: PT + f.innerH - h, w: bw, h, ...d }
  })
  return { bars, ticks: f.ticks, total: series.reduce((a, d) => a + d.count, 0) }
})

const categoryBars = computed(() => {
  const rows = props.charts?.categories || []
  const max = Math.max(1, ...rows.map((r) => r.count))
  return rows.map((r, i) => ({ ...r, pct: Math.max(4, Math.round((r.count / max) * 100)), color: palette[i % palette.length] }))
})

const statusDonut = computed(() => {
  const rows = props.charts?.statuses || []
  const total = rows.reduce((a, r) => a + r.count, 0)
  let offset = 25
  const slices = rows.map((r, i) => {
    const pct = total ? (r.count / total) * 100 : 0
    const slice = { ...r, pct, dash: `${pct.toFixed(2)} ${(100 - pct).toFixed(2)}`, offset, color: palette[i % palette.length] }
    offset -= pct
    return slice
  })
  return { total, slices }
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

    <section class="dashboard-chart-grid" aria-label="Portal graphs">
      <article class="card dashboard-panel">
        <div class="card-header bg-body d-flex justify-content-between align-items-center gap-3">
          <div><h2 class="h5 mb-1">News published</h2><p class="text-body-secondary fs-9 mb-0">Stories per day, last 14 days</p></div>
          <span class="badge badge-phoenix badge-phoenix-primary">{{ postsChart.total.toLocaleString() }} total</span>
        </div>
        <div class="card-body chart-body">
          <svg :viewBox="`0 0 ${CW} ${CH}`" class="chart-svg" role="img" aria-label="News published per day">
            <g v-for="t in postsChart.ticks" :key="t.y">
              <line :x1="PL" :x2="CW - PR" :y1="t.y" :y2="t.y" class="chart-grid" />
              <text :x="PL - 6" :y="t.y + 3" text-anchor="end" class="chart-text">{{ t.label }}</text>
            </g>
            <path :d="postsChart.area" class="chart-area" />
            <path :d="postsChart.line" class="chart-line" />
            <g v-for="(p, i) in postsChart.pts" :key="p.label">
              <circle :cx="p.x" :cy="p.y" r="3.5" class="chart-dot"><title>{{ p.label }}: {{ p.count }}</title></circle>
              <text v-if="i % 2 === 0" :x="p.x" :y="CH - 8" text-anchor="middle" class="chart-text">{{ p.label }}</text>
            </g>
          </svg>
        </div>
      </article>

      <article class="card dashboard-panel">
        <div class="card-header bg-body"><h2 class="h5 mb-1">News by status</h2><p class="text-body-secondary fs-9 mb-0">Share of all stories</p></div>
        <div class="card-body">
          <div v-if="statusDonut.total" class="donut-wrap">
            <svg viewBox="0 0 42 42" class="donut-svg" role="img" aria-label="News by status">
              <circle cx="21" cy="21" r="15.9155" fill="none" class="donut-track" stroke-width="5" />
              <circle v-for="s in statusDonut.slices" :key="s.label" cx="21" cy="21" r="15.9155" fill="none" :stroke="s.color" stroke-width="5" :stroke-dasharray="s.dash" :stroke-dashoffset="s.offset"><title>{{ s.label }}: {{ s.count }}</title></circle>
              <text x="21" y="21.5" text-anchor="middle" class="donut-total">{{ statusDonut.total.toLocaleString() }}</text>
              <text x="21" y="26" text-anchor="middle" class="donut-sub">stories</text>
            </svg>
            <ul class="donut-legend">
              <li v-for="s in statusDonut.slices" :key="s.label"><span class="legend-dot" :style="{ background: s.color }"></span><span class="flex-grow-1">{{ s.label }}</span><strong>{{ s.count.toLocaleString() }}</strong></li>
            </ul>
          </div>
          <p v-else class="text-body-secondary fs-9 mb-0 py-4 text-center">No stories yet.</p>
        </div>
      </article>

      <article class="card dashboard-panel">
        <div class="card-header bg-body"><h2 class="h5 mb-1">Top categories</h2><p class="text-body-secondary fs-9 mb-0">Stories per category</p></div>
        <div class="card-body">
          <div v-if="categoryBars.length" class="cat-bars">
            <div v-for="c in categoryBars" :key="c.name" class="cat-row">
              <div class="d-flex justify-content-between fs-9 mb-1"><span class="fw-semibold text-body-emphasis">{{ c.name }}</span><span class="text-body-secondary">{{ c.count.toLocaleString() }}</span></div>
              <div class="cat-track"><div class="cat-fill" :style="{ width: c.pct + '%', background: c.color }"></div></div>
            </div>
          </div>
          <p v-else class="text-body-secondary fs-9 mb-0 py-4 text-center">No categorized stories yet.</p>
        </div>
      </article>

      <article class="card dashboard-panel">
        <div class="card-header bg-body d-flex justify-content-between align-items-center gap-3">
          <div><h2 class="h5 mb-1">Visitors</h2><p class="text-body-secondary fs-9 mb-0">Daily visitors, last 14 days</p></div>
          <span class="badge badge-phoenix badge-phoenix-success">{{ visitorsChart.total.toLocaleString() }} total</span>
        </div>
        <div class="card-body chart-body">
          <svg :viewBox="`0 0 ${CW} ${CH}`" class="chart-svg" role="img" aria-label="Visitors per day">
            <g v-for="t in visitorsChart.ticks" :key="t.y">
              <line :x1="PL" :x2="CW - PR" :y1="t.y" :y2="t.y" class="chart-grid" />
              <text :x="PL - 6" :y="t.y + 3" text-anchor="end" class="chart-text">{{ t.label }}</text>
            </g>
            <g v-for="(b, i) in visitorsChart.bars" :key="b.label">
              <rect :x="b.x" :y="b.y" :width="b.w" :height="b.h" rx="3" class="chart-bar"><title>{{ b.label }}: {{ b.count }}</title></rect>
              <text v-if="i % 2 === 0" :x="b.x + b.w / 2" :y="CH - 8" text-anchor="middle" class="chart-text">{{ b.label }}</text>
            </g>
          </svg>
        </div>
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
.dashboard-chart-grid { display:grid; grid-template-columns:minmax(0,1.8fr) minmax(260px,.9fr); gap:1rem; margin-bottom:1.1rem; }
.chart-body { padding:.5rem 1rem 1rem; }.chart-svg { width:100%; height:auto; display:block; }
.chart-grid { stroke:var(--phoenix-border-color,#e3e6ed); stroke-width:1; stroke-dasharray:3 3; }.chart-text { fill:var(--phoenix-tertiary-color,#8a94a6); font-size:10px; }
.chart-area { fill:rgba(56,116,255,.12); }.chart-line { fill:none; stroke:#3874ff; stroke-width:2.5; stroke-linejoin:round; stroke-linecap:round; }.chart-dot { fill:#fff; stroke:#3874ff; stroke-width:2; }.chart-bar { fill:#16875b; }
.donut-wrap { display:flex; flex-direction:column; align-items:center; gap:1rem; }.donut-svg { width:170px; height:170px; }.donut-track { stroke:var(--phoenix-border-color,#e3e6ed); }.donut-total { font-size:6px; font-weight:800; fill:var(--phoenix-emphasis-color,#222834); }.donut-sub { font-size:2.6px; fill:var(--phoenix-tertiary-color,#8a94a6); }
.donut-legend { list-style:none; margin:0; padding:0; width:100%; }.donut-legend li { display:flex; align-items:center; gap:.55rem; padding:.3rem 0; font-size:.8rem; }.legend-dot { width:.6rem; height:.6rem; border-radius:50%; flex:none; }
.cat-bars { display:grid; gap:.85rem; }.cat-track { height:.55rem; border-radius:99px; background:var(--phoenix-border-color,#e3e6ed); overflow:hidden; }.cat-fill { height:100%; border-radius:99px; }
.dashboard-lower-grid { display:grid; grid-template-columns:minmax(0,1.8fr) minmax(260px,.9fr); gap:1rem; align-items:start; }
.dashboard-panel { border:1px solid var(--phoenix-border-color,#e3e6ed); border-radius:.75rem; box-shadow:0 2px 8px rgba(42,51,66,.035); overflow:hidden; }
.dashboard-panel .card-header { padding:1rem 1.15rem; border-bottom:1px solid var(--phoenix-border-color,#e3e6ed); }
.dashboard-news-table { min-width:560px; font-size:.82rem; }.dashboard-news-table th { padding:.75rem 1rem; color:var(--phoenix-tertiary-color,#8a94a6); font-size:.68rem; letter-spacing:.045em; text-transform:uppercase; white-space:nowrap; }.dashboard-news-table td { padding:.8rem 1rem; }.dashboard-story-title { max-width:420px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
.dashboard-side-panels { display:grid; gap:1rem; }.review-panel .card-body { padding:1.1rem; }.review-count { margin-top:.9rem; font-size:2rem; font-weight:800; line-height:1.15; color:var(--phoenix-emphasis-color,#222834); }
.activity-row { display:flex; align-items:center; gap:.7rem; padding:.75rem 0; border-bottom:1px solid var(--phoenix-border-color,#e3e6ed); font-size:.82rem; }.activity-row:last-child { border:0; }.activity-row strong { color:var(--phoenix-emphasis-color,#222834); }.dashboard-activity-icon { width:2rem;height:2rem;flex:none;display:grid;place-items:center;border-radius:.6rem;font-size:.8rem; }
.dashboard-empty { display:flex;flex-direction:column;align-items:center;text-align:center;padding:3rem 1rem; }.dashboard-empty-icon { width:3rem;height:3rem;display:grid;place-items:center;border-radius:50%;background:#eef2f8;color:#667085;font-size:1.2rem;margin-bottom:.8rem; }
@media(max-width:1100px) { .dashboard-chart-grid { grid-template-columns:minmax(0,1fr); }.dashboard-metrics { grid-template-columns:repeat(2,minmax(0,1fr)); }.dashboard-lower-grid { grid-template-columns:minmax(0,1fr); }.dashboard-side-panels { grid-template-columns:repeat(2,minmax(0,1fr)); } }
@media(max-width:600px) { .portal-dashboard-page { padding:1rem .75rem 1.5rem; }.dashboard-heading { align-items:flex-start; }.dashboard-heading .btn { white-space:nowrap; padding:.55rem .7rem; font-size:.78rem; }.dashboard-metrics { gap:.65rem; }.dashboard-metric { padding:.8rem; min-height:94px; gap:.6rem; }.dashboard-metric-icon { width:2.2rem;height:2.2rem; }.dashboard-metric-value { font-size:1.3rem; }.dashboard-metric-note { display:none; }.dashboard-side-panels { grid-template-columns:minmax(0,1fr); } }
</style>