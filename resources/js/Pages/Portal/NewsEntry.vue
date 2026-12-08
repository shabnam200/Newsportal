<script setup>
import { onBeforeUnmount, onMounted } from 'vue'

const props = defineProps({
  categoriesUrl: { type: String, required: true },
  reportersUrl: { type: String, required: true },
  storeUrl: { type: String, required: true },
  choicesUrl: { type: String, required: true },
  jqueryUrl: { type: String, required: true },
  summernoteUrl: { type: String, required: true },
  summernoteCssUrl: { type: String, required: true },
  newsTypes: { type: Array, default: () => [] },
  statusOptions: { type: Object, default: () => ({}) },
  defaultStatus: { type: [Number, String], required: true },
})

let activeRoot = null
let choicesInstance = null
let vendorLoad = null

function loadScript(src) {
  return new Promise((resolve, reject) => {
    const script = document.createElement('script')
    script.src = src
    script.onload = resolve
    script.onerror = () => reject(new Error(`Could not load ${src}`))
    document.head.appendChild(script)
  })
}

function loadVendors() {
  if (!vendorLoad) {
    vendorLoad = loadScript(props.choicesUrl)
      .then(() => loadScript(props.jqueryUrl))
      .then(() => loadScript(props.summernoteUrl))
  }
  return vendorLoad
}

function cloneTemplateChild(template, templateId) {
  const child = template?.firstElementChild
  if (!child) {
    throw new Error(`News Entry template "${templateId}" is empty or missing. Reload the page and try again.`)
  }
  return child.cloneNode(true)
}

onMounted(async () => {
  const pageRoot = document.getElementById('portal-inertia')
  const content = document.querySelector('#app .content')
  if (pageRoot && content) content.appendChild(pageRoot)

  try {
    let css = document.getElementById('news-entry-summernote-css')
    if (!css) {
      css = document.createElement('link')
      css.id = 'news-entry-summernote-css'
      css.rel = 'stylesheet'
      css.href = props.summernoteCssUrl
      document.head.appendChild(css)
    }
    await loadVendors();
(function(){
 const cfg=document.getElementById('news-config'), template=document.getElementById('news-module-template');
 if(!cfg)throw new Error('News Entry configuration was not found. Reload the page and try again.');
 const root=cloneTemplateChild(template,'news-module-template');template.remove();activeRoot=root;
 const mount=()=>{const host=document.getElementById('portal-module-host');if(!host)return false;host.replaceChildren(root);init();return true};
 if(!mount()){const ob=new MutationObserver(()=>{if(mount())ob.disconnect()});ob.observe(document.body,{childList:true,subtree:true})}
 function init(){const form=root.querySelector('#news-form'), csrf=document.querySelector('meta[name=csrf-token]').content, sections=root.querySelector('[data-sections]'), newsType=root.querySelector('[name="news_type"]'), reporterMetadataBox=root.querySelector('[data-reporter-metadata]'), reporterNameInput=root.querySelector('[name="reporter_name"]');let categoryRows=[],reporterRows=[];const reporterMetaCards=new Map();
  fetch(cfg.dataset.categories,{headers:{Accept:'application/json'}}).then(r=>r.json()).then(j=>{categoryRows=(j.data||[]).filter(x=>Number(x.status)===1);fillCat(1,null)});
  function fillCat(level,parent){const sel=root.querySelector('[data-cat-level="'+level+'"]'), label=sel.options[0].text;sel.innerHTML='';sel.add(new Option(label,''));const rows=categoryRows.filter(x=>Number(x.level)===level&&(level===1?x.parent_id===null:Number(x.parent_id)===Number(parent)));rows.forEach(x=>sel.add(new Option(x.name,x.id)));sel.disabled=!rows.length;if(level<3)fillCat(level+1,null)}
  root.querySelectorAll('[data-cat-level]').forEach(sel=>sel.addEventListener('change',()=>{const level=Number(sel.dataset.catLevel);if(level<3)fillCat(level+1,sel.value||null)}));
  function loadReporters(){return fetch(cfg.dataset.reporters,{headers:{Accept:'application/json'}}).then(r=>r.json()).then(j=>{reporterRows=j.data||[]})}loadReporters().then(renderReporters);
  function parseNewReporterNames(){const names=new Map();(reporterNameInput.value||'').split(/[,\n]+/).forEach(value=>{const name=value.trim().replace(/\s+/g,' ');if(name&&name.length<=100&&!names.has(name.toLocaleLowerCase()))names.set(name.toLocaleLowerCase(),name)});return [...names.values()]}
  function createReporterMetaCard(key,label,prefix,profile){let card=reporterMetaCards.get(key);if(!card){card=document.createElement('div');card.className='border rounded p-3 mb-3';const title=document.createElement('h6');title.className='mb-3';title.textContent=label;card.append(title);const row=document.createElement('div');row.className='row g-3';card.append(row);const addField=(caption,field,type,max)=>{const col=document.createElement('div');col.className='col-md-6';const lab=document.createElement('label');lab.className='form-label';lab.textContent=caption;const input=type==='textarea'?document.createElement('textarea'):document.createElement('input');input.className='form-control';if(type==='textarea')input.rows=2;else input.type=type;if(max)input.maxLength=max;input.dataset.metadataField=field;if(field==='meta_image')input.accept='image/jpeg,image/png,image/webp,image/gif,image/bmp';const feedback=document.createElement('div');feedback.className='invalid-feedback';col.append(lab,input,feedback);row.append(col);return input};addField('Meta title','meta_title','text',255).value=profile.meta_title||'';addField('Meta description','meta_description','textarea',500).value=profile.meta_description||'';addField('Meta keywords','meta_keywords','text',500).value=profile.meta_keywords||'';const imageInput=addField('Meta image','meta_image','file');if(profile.meta_image_url){const image=document.createElement('img');image.src=profile.meta_image_url;image.alt='Current reporter meta image';image.className='news-preview mt-2';imageInput.insertAdjacentElement('afterend',image);const removeLabel=document.createElement('label');removeLabel.className='form-check mt-2';const checkbox=document.createElement('input');checkbox.className='form-check-input';checkbox.type='checkbox';checkbox.value='1';checkbox.dataset.metadataField='clear_meta_image';const text=document.createElement('span');text.className='form-check-label ms-2';text.textContent='Remove current meta image';removeLabel.append(checkbox,text);imageInput.parentElement.append(removeLabel);imageInput.onchange=()=>{if(imageInput.files.length)checkbox.checked=false}}reporterMetaCards.set(key,card)}card.querySelector('h6').textContent=label;card.querySelectorAll('[data-metadata-field]').forEach(input=>{input.name=prefix+'['+input.dataset.metadataField+']'});return card}
  function renderReporterMetadata(){reporterMetadataBox.replaceChildren();const selected=[...root.querySelectorAll('[data-reporters] select')].map(select=>reporterRows.find(row=>String(row.id)===select.value)).filter(Boolean);selected.forEach(row=>reporterMetadataBox.append(createReporterMetaCard('reporter:'+row.id,row.name,'reporter_metadata['+row.id+']',row)));parseNewReporterNames().forEach((name,index)=>reporterMetadataBox.append(createReporterMetaCard('new:'+name.toLocaleLowerCase(),name,'new_reporter_metadata['+index+']',{})));if(!selected.length&&!parseNewReporterNames().length){const note=document.createElement('p');note.className='form-text mb-0';note.textContent='Select or enter a reporter to add optional profile metadata.';reporterMetadataBox.append(note)}}
  function renderReporters(){const box=root.querySelector('[data-reporters]'),has=reporterRows.length>0;box.innerHTML='';root.querySelector('[data-add-reporter]').classList.toggle('d-none',!has);root.querySelector('[data-reporters-label]').classList.toggle('d-none',!has);root.querySelector('[data-reporters-empty]').classList.toggle('d-none',has);if(has)addReporter();renderReporterMetadata()}
  function syncReporters(){const selects=[...root.querySelectorAll('[data-reporters] select')],chosen=selects.map(s=>s.value).filter(Boolean);selects.forEach(s=>[...s.options].forEach(o=>{o.disabled=o.value!==''&&o.value!==s.value&&chosen.includes(o.value)}));root.querySelector('[data-add-reporter]').disabled=selects.length>=reporterRows.length;renderReporterMetadata()}
  function addReporter(){const box=root.querySelector('[data-reporters]');if(box.querySelectorAll('select').length>=reporterRows.length)return;const wrap=document.createElement('div');wrap.className='input-group mb-2';const select=document.createElement('select');select.className='form-select';select.innerHTML='<option value="">Select reporter</option>';select.name='reporter_ids[]';reporterRows.forEach(r=>{const dup=reporterRows.filter(x=>x.name.toLowerCase()===r.name.toLowerCase()).length>1;select.add(new Option(dup?r.name+' (ID '+r.id+')':r.name,String(r.id)))});select.onchange=syncReporters;wrap.append(select);if(box.querySelectorAll('select').length){const rm=document.createElement('button');rm.type='button';rm.className='btn btn-phoenix-danger';rm.title='Remove reporter';rm.setAttribute('aria-label','Remove reporter');rm.textContent='\u00d7';rm.onclick=()=>{wrap.remove();syncReporters()};wrap.append(rm)}box.append(wrap);syncReporters()}
  reporterNameInput.addEventListener('input',renderReporterMetadata);
  function renumber(){const cards=[...sections.children];cards.forEach((c,i)=>{c.querySelector('[data-number]').textContent=i+1;c.querySelector('[data-remove]').classList.toggle('d-none',i===0);c.querySelector('[data-remove]').onclick=()=>{if($(c.querySelector('[data-text]')).next('.note-editor').length)$(c.querySelector('[data-text]')).summernote('destroy');c.remove();renumber()};c.querySelectorAll('[data-image],[data-image-url],[data-video],[data-caption],[data-text],[data-kind],[data-cover]').forEach(el=>{const key=el.dataset.image!==undefined?'image':el.dataset.imageUrl!==undefined?'image_url':el.dataset.video!==undefined?'video_link':el.dataset.caption!==undefined?'caption':el.dataset.text!==undefined?'text':el.dataset.kind!==undefined?'media_type':'is_cover';el.name='sections['+i+']['+key+']'});});const imgs=cards.filter(c=>!c.querySelector('[data-kind]').checked);let cover=imgs.find(c=>c.querySelector('[data-cover]').checked)||imgs[0];cards.forEach(c=>{const radio=c.querySelector('[data-cover]');radio.checked=c===cover;radio.disabled=c.querySelector('[data-kind]').checked;});root.querySelector('[data-add-section]').disabled=cards.length>=30}
  function applyNewsTypeToSection(card){const selectedType=(newsType.selectedOptions[0]?.textContent||'').trim().toLowerCase();const useVideo=selectedType.includes('video');const kind=card.querySelector('[data-kind]');kind.checked=useVideo;card.querySelector('[data-image-wrap]').classList.toggle('d-none',useVideo);card.querySelector('[data-video-wrap]').classList.toggle('d-none',!useVideo);card.querySelector('[data-kind-label]').textContent=useVideo?'Video para (switch to image)':'Image para (switch to video)'}
  newsType.addEventListener('change',()=>{[...sections.children].forEach(applyNewsTypeToSection);renumber()});
  function addSection(){if(sections.children.length>=30)return;const c=cloneTemplateChild(document.getElementById('news-section-template'),'news-section-template');sections.append(c);const kind=c.querySelector('[data-kind]'),imageUrl=c.querySelector('[data-image-url]'),imageFile=c.querySelector('[data-image]'),preview=c.querySelector('[data-preview]');kind.onchange=()=>{c.querySelector('[data-image-wrap]').classList.toggle('d-none',kind.checked);c.querySelector('[data-video-wrap]').classList.toggle('d-none',!kind.checked);c.querySelector('[data-kind-label]').textContent=kind.checked?'Video para (switch to image)':'Image para (switch to video)';renumber()};c.querySelector('[data-cover]').onchange=()=>{sections.querySelectorAll('[data-cover]').forEach(r=>{if(r!==c.querySelector('[data-cover]'))r.checked=false})};imageFile.onchange=e=>{const f=e.target.files[0];if(f){imageUrl.value='';preview.src=URL.createObjectURL(f);preview.classList.remove('d-none')}};imageUrl.oninput=()=>{if(imageUrl.value.trim()){imageFile.value='';preview.src=imageUrl.value.trim();preview.classList.remove('d-none')}else if(!imageFile.files[0])preview.classList.add('d-none')};$(c.querySelector('[data-text]')).summernote({height:180,toolbar:[['style',['style']],['font',['bold','italic','underline']],['para',['ul','ol']],['insert',['link']],['history',['undo','redo']]],styleTags:['p','h2','h3','h4']});applyNewsTypeToSection(c);renumber();root.querySelector('[data-add-section]').disabled=sections.children.length>=30}
  root.querySelector('[data-add-section]').onclick=addSection;root.querySelector('[data-add-reporter]').onclick=addReporter;addSection();
  const tagsInput=root.querySelector('[data-tags]');let choices=null;if(window.Choices)choices=new Choices(tagsInput,{delimiter:',',editItems:true,duplicateItemsAllowed:false,removeItemButton:true,addItems:true,addItemFilter:v=>v.trim().length>0&&v.length<=250,customAddItemText:v=>v.length>250?'Tag must be 250 characters or fewer': 'Press Enter to add <b>'+v+'</b>',maxItemCount:20,shouldSort:false});choicesInstance=choices;
  // Keep Enter available to Choices for adding the current tag, but stop the
  // browser's implicit form submission from saving the news at the same time.
  tagsInput.addEventListener('keydown',e=>{if(e.key==='Enter')e.preventDefault()});
  function errors(map){const unmatched=[];root.querySelectorAll('.is-invalid').forEach(x=>x.classList.remove('is-invalid'));root.querySelectorAll('.invalid-feedback').forEach(x=>{x.textContent='';x.classList.remove('d-block')});Object.entries(map||{}).forEach(([key,msgs])=>{if(key==='sections'){const fb=root.querySelector('[data-error="sections"]');fb.textContent=msgs[0];fb.classList.add('d-block');return}const m=key.match(/^sections\.(\d+)\.(image|image_url|video_link|text|caption)$/);let el;if(m){const c=sections.children[m[1]],selector={image:'image',image_url:'image-url',video_link:'video',caption:'caption',text:'text'}[m[2]];el=c&&c.querySelector('[data-'+selector+']')}else{const name=key.replace(/\.(\d+|[^.]+)/g,'[$1]');el=form.querySelector('[name="'+key+'"]')||form.querySelector('[name="'+name+'"]')}if(el){el.classList.add('is-invalid');const fb=el.parentElement.querySelector('.invalid-feedback');if(fb){fb.textContent=msgs[0];fb.classList.add('d-block')}}else unmatched.push(key+': '+(msgs||[]).join(' '))});return unmatched}
  function showError(message,details){document.querySelectorAll('[data-news-error]').forEach(n=>n.remove());const alert=document.createElement('div');alert.className='news-toast alert alert-subtle-danger';alert.setAttribute('role','alert');alert.dataset.newsError='1';const title=document.createElement('div');title.className='fw-bold pe-4';title.textContent=message||'Unable to save news.';alert.append(title);if(details&&details.length){const list=document.createElement('ul');list.className='mb-0 mt-2';details.forEach(text=>{const item=document.createElement('li');item.textContent=text;list.append(item)});alert.append(list)}const close=document.createElement('button');close.type='button';close.className='btn-close position-absolute top-0 end-0 m-2';close.setAttribute('aria-label','Close');close.onclick=()=>alert.remove();alert.append(close);document.body.append(alert)}
  form.onsubmit=async e=>{e.preventDefault();errors({});const fd=new FormData(form);Array.from(fd.keys()).filter(k=>k.startsWith('sections[')||k==='tags[]'||k==='tags'||k==='reporter_ids[]').forEach(k=>fd.delete(k));[...sections.children].forEach((c,i)=>{fd.append(`sections[${i}][media_type]`,c.querySelector('[data-kind]').checked?'2':'1');fd.append(`sections[${i}][caption]`,c.querySelector('[data-caption]').value);fd.append(`sections[${i}][text]`,$(c.querySelector('[data-text]')).summernote('code'));fd.append(`sections[${i}][is_cover]`,c.querySelector('[data-cover]').checked?'1':'0');if(c.querySelector('[data-kind]').checked)fd.append(`sections[${i}][video_link]`,c.querySelector('[data-video]').value);else{fd.append(`sections[${i}][image_url]`,c.querySelector('[data-image-url]').value.trim());if(c.querySelector('[data-image]').files[0])fd.append(`sections[${i}][image]`,c.querySelector('[data-image]').files[0])}});root.querySelectorAll('[data-reporters] select').forEach(select=>{if(select.value)fd.append('reporter_ids[]',select.value)});if(choices)choices.getValue(true).forEach(v=>fd.append('tags[]',v));try{const r=await fetch(cfg.dataset.store,{method:'POST',headers:{Accept:'application/json','X-CSRF-TOKEN':csrf,'X-Requested-With':'XMLHttpRequest'},body:fd});let j;try{j=await r.json()}catch(parseError){showError('The server returned an unreadable response (HTTP '+r.status+').');return}if(!r.ok){const unmatched=errors(j.errors||{});showError(j.message||('Request failed (HTTP '+r.status+').'),unmatched);return}const toast=document.createElement('div');toast.className='news-toast alert alert-subtle-success';toast.textContent='News saved. ID: '+j.id;document.body.append(toast);setTimeout(()=>toast.remove(),5000);form.reset();reporterMetaCards.clear();[...sections.children].forEach(c=>$(c.querySelector('[data-text]')).summernote('destroy'));sections.innerHTML='';addSection();if(choices)choices.removeActiveItems();loadReporters().then(renderReporters);fillCat(1,null)}catch(err){showError('Network error. The news could not be saved.',[err.message||'The request did not reach the server.'])}};
 }
})();
  } catch (error) {
    console.error(error)
    const alert = document.createElement('div')
    alert.className = 'news-toast alert alert-subtle-danger'
    alert.textContent = error.message || 'The News Entry editor could not be loaded.'
    document.body.appendChild(alert)
  }
})

onBeforeUnmount(() => {
  if (activeRoot && window.jQuery) {
    activeRoot.querySelectorAll('[data-text]').forEach((textarea) => {
      const field = window.jQuery(textarea)
      if (field.next('.note-editor').length) field.summernote('destroy')
    })
  }
  choicesInstance?.destroy()
  choicesInstance = null
  activeRoot = null
})
</script>
<template>
<div class="news-entry-page"><div id="portal-module-host"></div>

<div id="news-config" class="d-none" :data-categories="categoriesUrl" :data-reporters="reportersUrl" :data-store="storeUrl"></div>
<div id="news-section-template" class="d-none">
  <div class="news-section-card" data-section-card>
    <div class="d-flex justify-content-between align-items-center mb-3"><h5 class="mb-0">Para <span data-number></span></h5><button type="button" class="btn btn-sm btn-outline-danger" data-remove>Remove</button></div>
    <div class="row g-3">
      <div class="col-12"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" data-kind><label class="form-check-label" data-kind-label>Image para (switch to video)</label></div></div>
      <div class="col-md-6" data-image-wrap><label class="form-label">Image file</label><input class="form-control" type="file" accept=".jpg,.jpeg,.png,.webp,.gif" data-image><label class="form-label mt-2">Or image URL <span class="text-danger">*</span></label><input class="form-control" type="url" maxlength="500" placeholder="https://example.com/image.jpg" data-image-url><div class="form-text">Upload an image or paste its direct URL.</div><div class="invalid-feedback"></div><div class="mt-2 d-flex align-items-center gap-3"><img class="news-preview d-none" data-preview alt="Image preview"><label class="form-check-label"><input class="form-check-input" type="radio" data-cover> Cover image</label></div></div>
      <div class="col-md-6 d-none" data-video-wrap><label class="form-label">Video link <span class="text-danger">*</span></label><input class="form-control" type="url" maxlength="255" data-video><div class="invalid-feedback"></div></div>
      <div class="col-md-6"><label class="form-label">Caption</label><input class="form-control" maxlength="300" data-caption><div class="invalid-feedback"></div></div>
      <div class="col-12"><label class="form-label">Section text</label><textarea class="form-control" data-text></textarea><div class="invalid-feedback"></div></div>
    </div>
  </div>
</div>
<div id="news-module-template" class="d-none">
<div class="news-module">
 <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4"><div><h2 class="mb-1 text-body-emphasis">News Entry</h2><p class="mb-0 text-body-tertiary">Create and publish a news story</p></div><button type="submit" form="news-form" class="btn btn-primary news-save-button">Save news</button></div>
 <form id="news-form" novalidate>
  <div class="card mb-3"><div class="card-header"><h4 class="card-title mb-0">Category</h4></div><div class="card-body"><div class="row g-3">
   <div class="col-md-4"><label class="form-label">Category <span class="text-danger">*</span></label><select class="form-select" name="cat_id" data-cat-level="1" required><option value="">Choose category</option></select><div class="invalid-feedback"></div></div>
   <div class="col-md-4"><label class="form-label">Sub category</label><select class="form-select" name="cat_child_1" data-cat-level="2" disabled><option value="">Choose sub category</option></select><div class="invalid-feedback"></div></div>
   <div class="col-md-4"><label class="form-label">Sub-sub category</label><select class="form-select" name="cat_child_2" data-cat-level="3" disabled><option value="">Choose sub-sub category</option></select><div class="invalid-feedback"></div></div>
  </div></div></div>
  <div class="card mb-3"><div class="card-header"><h4 class="card-title mb-0">News info</h4></div><div class="card-body"><div class="row g-3">
   <div class="col-md-4"><label class="form-label">News status</label><select class="form-select" name="news_status"><option v-for="(label, key) in statusOptions" :key="key" :value="key" :selected="String(key) === String(defaultStatus)">{{ label }}</option></select><div class="invalid-feedback"></div></div>
   <div class="col-md-4"><label class="form-label">News type</label><select class="form-select" name="news_type"><option v-for="type in newsTypes" :key="type.news_type_id" :value="type.news_type_id">{{ type.type_name }}</option></select><div class="invalid-feedback"></div></div>
   <div class="col-md-4"><label class="form-label">News caption</label><input class="form-control" name="headline_tag" maxlength="100"><div class="invalid-feedback"></div></div>
   <div class="col-12"><label class="form-label">Heading <span class="text-danger">*</span></label><input class="form-control" name="news_headline" maxlength="250" required><div class="invalid-feedback"></div></div>
   <div class="col-12"><label class="form-label">Sub heading</label><input class="form-control" name="news_sub_headline" maxlength="400"><div class="invalid-feedback"></div></div>
   <div class="col-12"><label class="form-label">Brief</label><textarea class="form-control" name="news_details_brief" maxlength="400" rows="3"></textarea><div class="invalid-feedback"></div></div>
  </div></div></div>
  <div class="card mb-3"><div class="card-header d-flex justify-content-between align-items-center"><h4 class="card-title mb-0">News details</h4><button type="button" class="btn btn-sm btn-outline-primary" data-add-section>+ Add section</button></div><div class="card-body"><div data-sections></div><div class="invalid-feedback" data-error="sections"></div></div></div>
  <div class="card mb-3"><div class="card-header"><h4 class="card-title mb-0">Tags</h4></div><div class="card-body"><label class="form-label">Tags</label><input class="form-control" data-tags placeholder="Type a tag and press Enter or comma"><div class="form-text">Up to 20 tags, 250 characters each.</div><div class="invalid-feedback"></div></div></div>
  <div class="card mb-3"><div class="card-header"><h4 class="card-title mb-0">Reporter</h4></div><div class="card-body">
   <label class="form-label" data-reporters-label>Select reporter</label>
   <div data-reporters></div>
   <p class="text-body-tertiary fs-9 mb-0 d-none" data-reporters-empty>No reporters saved yet. Type the first reporter's name below.</p>
   <button class="btn btn-phoenix-primary btn-sm" type="button" data-add-reporter>+ Add another reporter</button>
   <hr class="my-3">
   <label class="form-label">New reporter</label><input class="form-control" name="reporter_name" maxlength="250" placeholder="Type a name"><div class="invalid-feedback"></div><div class="form-text">Not in the list? Type the name here. Separate several names with commas. If a different person has the same name as someone in the list, add a detail, e.g. "Rahim (Sylhet)".</div>
   <hr class="my-3"><h5 class="mb-2">Reporter metadata <small class="text-body-tertiary">(optional)</small></h5><p class="form-text">Each reporter has separate metadata. Blank fields use the Portal Info defaults.</p><div data-reporter-metadata></div>
  </div></div>
  <div class="card mb-3"><div class="card-header"><h4 class="card-title mb-0">News source</h4></div><div class="card-body row g-3"><div class="col-md-6"><label class="form-label">Source</label><input class="form-control" name="news_source" maxlength="150"><div class="invalid-feedback"></div></div><div class="col-md-6"><label class="form-label">Source link</label><input class="form-control" name="news_source_link" type="url" maxlength="500"><div class="invalid-feedback"></div></div></div></div>
  <div class="card mb-3"><div class="card-header"><h4 class="card-title mb-0">News SEO metadata <small class="text-body-tertiary">(optional)</small></h4></div><div class="card-body"><div class="row g-3">
   <div class="col-md-6"><label class="form-label">Meta title</label><input class="form-control" name="seo_title" maxlength="250"><div class="invalid-feedback"></div></div>
   <div class="col-md-6"><label class="form-label">Meta keywords</label><input class="form-control" name="seo_keyword" maxlength="350"><div class="invalid-feedback"></div></div>
   <div class="col-md-6"><label class="form-label">Meta description</label><textarea class="form-control" name="seo_description" maxlength="400" rows="3"></textarea><div class="invalid-feedback"></div></div>
   <div class="col-md-6"><label class="form-label">Meta image</label><input class="form-control" type="file" name="seo_image" accept="image/jpeg,image/png,image/webp,image/gif,image/bmp"><div class="invalid-feedback"></div><div class="form-text">If left blank, the news cover photo is used (then the portal default image).</div></div>
  </div></div></div>
 </form>
 <div class="d-flex justify-content-end mb-4"><button type="submit" form="news-form" class="btn btn-primary news-save-button">Save news</button></div>
</div></div>
<div class="news-toast d-none" data-news-toast></div>

</div>
</template>
<style>

.news-module .news-section-card{border:1px solid var(--phoenix-border-color);border-radius:.5rem;padding:1rem;margin-bottom:1rem}.news-module .news-preview{width:5rem;height:4rem;object-fit:cover;border-radius:.35rem}.news-module .note-editor{border-color:var(--phoenix-border-color);background:var(--phoenix-emphasis-bg)}.news-module .note-toolbar,.news-module .note-editing-area,.news-module .note-statusbar{background:var(--phoenix-card-bg);color:var(--phoenix-body-color);border-color:var(--phoenix-border-color)}.news-module .note-editable{color:var(--phoenix-body-color)}.news-module .news-save-button{flex:none}@media (max-width:767.98px){.news-module .news-section-card{padding:.75rem}}.news-toast{position:fixed;top:5rem;left:50%;transform:translateX(-50%);z-index:2100;width:min(34rem,92vw)}

</style>
