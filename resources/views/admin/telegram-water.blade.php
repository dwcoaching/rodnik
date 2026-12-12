<!doctype html>
<html lang="en">
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>Water reports · Rodnik.today</title>
<style>
*{box-sizing:border-box}body{margin:0;background:#f3f6f7;color:#183541;font:15px/1.48 system-ui,sans-serif}
main,header>div{max-width:1220px;margin:auto;padding:20px 26px}header{background:#123845;color:white}
.row,nav{display:flex;align-items:center;gap:12px;flex-wrap:wrap}.spread{justify-content:space-between}
header b{font-size:19px;letter-spacing:-.6px}header span{color:#c7e5e9}h1{font-size:26px;margin:6px 0;letter-spacing:-.7px}h2{font-size:17px;margin:0}
a{color:#076b80;font-weight:600;text-underline-offset:3px}nav{margin:0 0 20px}nav select{min-width:0;flex:1}#filters{margin-bottom:12px}#filters select{max-width:100%}
small,.hint{color:#536b76;font-size:13px}article{display:grid;grid-template-columns:1fr 1.08fr;gap:20px;align-items:start}
section{min-width:0;background:white;border:1px solid #d9e3e7;padding:20px;border-radius:14px}
label,summary{font-weight:600;font-size:14px}input,select,textarea,button,.btn{font:inherit;border:1px solid #c5d5da;border-radius:8px;background:white;color:inherit;padding:9px 12px}
input,select,textarea{max-width:100%;accent-color:#00796e}textarea{width:100%;resize:vertical;display:block;margin:4px 0 12px;line-height:1.4}
button,summary,.btn{cursor:pointer}button,.btn{font-weight:600;text-decoration:none}button:hover,.btn:hover{background:#e8f4f3}
button.primary{background:#006c63;border-color:#006c63;color:white}button.primary:hover{background:#00574f}
iframe{display:block;width:100%;height:520px;border:0;margin-top:12px}
.pin,details,.notice{border:1px solid #dbe5e8;border-radius:9px;padding:12px;margin:10px 0}.pin:has(:checked),.notice{background:#e5f6ef;border-color:#99d3be}
.warn{background:#fff5e3;border-color:#eed19c;color:#714611}.fields{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:8px;margin:12px 0}
.fields input,.fields select{display:block;width:100%;margin-top:4px;padding:8px 5px}p{margin:8px 0 12px}summary{cursor:pointer}
.tag{color:#007467;font-weight:700;font-size:12px;text-transform:uppercase;letter-spacing:1px}
hr{border:none;border-top:1px solid #e4ebee;margin:16px 0}progress{accent-color:#2acfb7;width:110px}
@media(max-width:850px){article{display:block}section{margin-bottom:14px}main,header>div{padding:14px}nav select{flex-basis:100%}iframe{height:430px}.fields{grid-template-columns:1fr 1fr}section{padding:14px}}
#description{white-space:pre-wrap;overflow-wrap:anywhere;margin:10px 0 0}
.preview{border-left:3px solid #00796e;background:#f2f8f7;padding:15px;border-radius:4px}
#saved-tags{font-weight:600;color:#07695e;margin-top:5px;font-size:14px}
.photos{display:grid;grid-template-columns:repeat(auto-fit,minmax(132px,1fr));gap:10px;margin:12px 0}
.photo{border:2px solid #dbe5e8;border-radius:10px;overflow:hidden}
.photo:has(:checked){border-color:#00796e;background:#e5f6ef}
.photo label{display:block;padding:7px;cursor:pointer}
.photo button{padding:0;display:block;width:100%;border:none;background:#eef2f4;border-radius:0;cursor:zoom-in}
.photo img{display:block;object-fit:contain;height:155px;width:100%}
.photo:has(input:not(:checked)) img{opacity:.55}
dialog{padding:12px;border:0;border-radius:12px;max-width:96vw}
dialog::backdrop{background:#10232dcc}
dialog img{max-height:76vh;max-width:88vw;display:block;margin-bottom:8px}
.passage{white-space:pre-wrap;overflow-wrap:anywhere;color:#596575;line-height:1.55;margin:6px 0 16px}
.passage mark{background:#ffeb94;color:#332800;box-decoration-break:clone}
#ru{background:#f4f6f7}
</style>
<body>
@php
$labels=['easy'=>'Easy · 1 clear match','review'=>'Needs review · multiple options','absent'=>'Absent · create a source'];
$browse=fn($id)=>route('telegram-water',$filters+['item'=>$id]);
$submit=fn($id)=>route('telegram-water.store',$filters+['key'=>$id]);
$keys=array_keys($items);
$pos=array_search($key,$keys);
$canCreate=$item['type'] && !$sources->contains(fn($s)=>$s->distance<=25);
@endphp
<header><div class="row spread"><b>Rodnik.today <span> / Water reports</span></b><span class="row">{{ $reviewer->name }} · Admin <progress value="{{ count($done)+count($dismissed) }}" max="{{ count($items) }}"></progress> {{ count($done) }} added · {{ count($dismissed) }} dismissed · {{ count($pending) }} pending</span></div></header>
<main>
<form id="filters" class="row" method="get" action="{{ route('telegram-water') }}">
<label>Region
<select aria-label="Region" name="region" id="region" onchange="this.form.submit()">
<option value="">All routes</option>
@foreach(['Lycian Way','Datça','Carian Trail'] as $name)
<option @selected(($filters['region']??'')===$name)>{{ $name }}</option>
@endforeach
</select></label>
<label>Source match
<select aria-label="Source match" name="match" id="match" onchange="this.form.submit()">
<option value="">All matches ({{ array_sum($counts) }})</option>
@foreach($labels as $value=>$label)
<option value="{{ $value }}" @selected(($filters['match']??'')===$value) @disabled(!$counts[$value])>{{ $label }} ({{ $counts[$value] }})</option>
@endforeach
</select></label>
<noscript><button>Apply</button></noscript>
</form>
@if(session('emptyFilter'))<div class="notice">{{ session('emptyFilter') }}</div>@endif
<nav>
<select onchange="location.href=this.value" id="index" aria-label="Choose observation">
@foreach($items as $id=>$row)
<option value="{{ $browse($id) }}" @selected($key===$id)>{{ isset($done[$id])?'✓ ':(isset($dismissed[$id])?'Dismissed · ':'') }}{{ $loop->iteration }} · {{ $row['area'] }} · {{ $row['visitedAt'] }} · {{ $row['type'] ?: '#'.explode(',',$row['target'])[0] }}</option>
@endforeach
</select>
<a class="btn" href="{{ $browse($keys[($pos+count($keys)-1)%count($keys)]) }}" id="prev">← Previous</a>
<a class="btn" href="{{ $browse($keys[($pos+1)%count($keys)]) }}" id="next">Next →</a>
</nav>
@if(session('dismissedKey') && session('dismissedKey') !== $key)
<form class="notice row spread" method="post" action="{{ $submit(session('dismissedKey')) }}">
@csrf
<span>Draft dismissed. Nothing was published.</span>
<button name="decision" value="restore">Undo dismissal</button>
</form>
@endif
@if(!$pending)<div class="notice">All drafts in this view reviewed. Choose a dismissed draft above to restore it.</div>@endif
@if($errors->any())<div class="notice warn">{{ $errors->first() }}</div>@endif
<div class="row spread"><div><div class="tag">{{ $item['region']==='Datça'?'Carian Trail · Datça Peninsula':$item['region'] }} · {{ $pos+1 }}/{{ count($items) }} · {{ $labels[$item['match']] }}</div>
<h1>{{ $item['area'] }}</h1></div>
@if($next)<a id="pending" href="{{ $browse($next) }}">Next pending →</a>@endif</div>
<article>
<section>
<div class="row spread"><h2>Original post & photos</h2><small>{{ $item['date'] }}</small></div>
<h3>Suggested for {{ $item['type'] ? $item['target'] : '#'.str_replace(',', ' or #', $item['target']) }}</h3>
<a class="btn" target="_blank" rel="noopener" href="/#m=18/{{ $item['postLat'] }}/{{ $item['postLon'] }}">Center Rodnik on Telegram location ↗</a>
<p class="hint">{{ $item['postLat'] }}, {{ $item['postLon'] }}</p>
<p class="hint">Only the highlighted words go into the Russian quote. […] marks a gap.</p>
@foreach($passages as $id => $chunks)
<a href="https://t.me/LikyaYoluinfo/{{ $id }}" target="_blank" rel="noopener noreferrer">Telegram #{{ $id }} ↗</a>
<div class="passage" lang="ru">@foreach($chunks as [$highlight, $text])@if($highlight)<mark>{{ $text }}</mark>@else{{ $text }}@endif@endforeach</div>
@endforeach
<hr>
@foreach($item['messages'] as $message)
@if(!$loop->first)<hr>@endif
<a target="_blank" rel="noopener noreferrer" href="https://t.me/LikyaYoluinfo/{{ $message }}">{{ $loop->first?'Open in Telegram':'Related post' }} #{{ $message }} ↗</a>
<iframe title="Telegram post {{ $message }}" referrerpolicy="no-referrer" loading="{{ $loop->first?'eager':'lazy' }}" src="https://t.me/LikyaYoluinfo/{{ $message }}?embed=1&mode=tme"></iframe>
@endforeach
<p class="hint">If the Telegram preview is unavailable, use the post link above.</p>
</section>
<section>
@if(isset($done[$key]))
<div class="notice"><b>Published as {{ $done[$key]->user->name }}</b><br><a href="/{{ $done[$key]->spring_id }}/" target="_blank">View source #{{ $done[$key]->spring_id }} ↗</a> · Report #{{ $done[$key]->id }}</div>
<p style="white-space:pre-line">{{ $done[$key]->comment }}</p>
<div class="photos">
@foreach($done[$key]->photos as $photo)
<a href="{{ $photo->url }}" class="photo" target="_blank"><img src="{{ $photo->url }}" alt="Published photo {{ $loop->iteration }}"></a>
@endforeach
</div>
@elseif(isset($dismissed[$key]))
<div class="notice"><b>Dismissed</b> · Nothing was published.</div>
<p>{{ $item['en'] }}</p><p lang="ru">{{ $item['ru'] }}</p>
<form method="post" action="{{ $submit($key) }}">
@csrf
<button name="decision" value="restore">Restore draft</button>
</form>
@else
<form method="post" action="{{ $submit($key) }}" class="row spread" id="dismiss">
@csrf
<span class="hint">No report needed?</span>
<button name="decision" value="dismiss">Dismiss</button>
</form>
<hr>
<form method="post" action="{{ $submit($key) }}" id="publish" data-reviewer="{{ $reviewer->name }}">
@csrf
<div class="row spread"><h2>Rodnik source</h2><small>{{ $item['type']?'Check the location':'Existing source' }}</small></div>

@if($sources->count()>1 || ($canCreate && $sources->isNotEmpty()))<div class="notice warn">Check the pin and existing reports before choosing a location.</div>@endif
@foreach($sources as $source)
<div class="pin">
<div class="row spread">
<label><input required type="radio" name="target" value="{{ $source->id }}" @checked(old('target',($sources->count()===1 && !$canCreate)?$source->id:null)==$source->id)> {{ $source->type ?: 'Water source' }} · {{ $source->distance }} m from Telegram point</label>
<a target="_blank" href="/{{ $source->id }}/">#{{ $source->id }} ↗</a></div>
<small>{{ $source->latitude }}, {{ $source->longitude }} · {{ $source->visibleReports->count() }} {{ Str::plural('report', $source->visibleReports->count()) }}</small>
@if($source->visibleReports->isNotEmpty())
<details><summary>History · latest {{ $source->visibleReports->first()->visited_at?->toDateString() ?? 'undated' }}</summary>
@foreach($source->visibleReports as $report)
<p><b>{{ $report->visited_at?->toDateString() ?? 'Undated' }} · {{ $report->state?->value }}</b><br>{{ $report->comment }}</p>
@endforeach
</details>
@endif
</div>
@endforeach
@if($canCreate)
<div class="pin">
<label><input required name="target" type="radio" value="new" @checked(old('target')==='new')> Create a new source at this pin</label>
<select aria-label="New source type" name="type">@foreach(\App\Models\Spring::TYPES as $type)<option @selected(old('type',$item['type'])===$type)>{{ $type }}</option>@endforeach</select>
<p><label><input type="checkbox" name="confirm_new" value="1"> I checked the map and this is a separate source.</label></p>
</div>
@endif
@if(!$canCreate && $sources->isEmpty())<div class="notice warn">This source is unavailable. Skip this item.</div>@endif
<hr>
<h2>Report draft</h2>
<div class="fields">
<label>Visit date<input type="date" name="visited_at" max="{{ $item['date'] }}" value="{{ old('visited_at',$item['visitedAt']) }}"></label>
<label>Water<select name="state">@foreach([''=>'Unknown','running'=>'Has water','dripping'=>'Trickle','dry'=>'Dry','notfound'=>'Not found'] as $v=>$label)<option value="{{ $v }}" @selected(old('state',$item['state'])===$v)>{{ $label }}</option>@endforeach</select></label>
<label>Quality<select name="quality">@foreach([''=>'Unrated','uncertain'=>'Uncertain','bad'=>'Bad','good'=>'Good'] as $v=>$label)<option value="{{ $v }}" @selected(old('quality',$item['quality'])===$v)>{{ $label }}</option>@endforeach</select></label>
</div>
<p class="hint">{{ $item['dateNote'] }} Telegram post · {{ $item['date'] }}</p>
<div class="row">
@foreach(['access_limited'=>'Limited access','broken'=>'Broken','littered'=>'Littered'] as $name=>$label)
<label><input type="checkbox" name="{{ $name }}" value="1" @checked(old($name, !session()->hasOldInput() && in_array($name,$item['tags'],true)))> {{ $label }}</label>
@endforeach
</div>
<p class="hint">Suggested conditions come from the post. Review them before publishing.</p>
<hr>
<label for="en">English · meaning</label>
<textarea id="en" name="en" required rows="3">{{ old('en',$item['en']) }}</textarea>
<label for="ru">Русский · дословно из Telegram</label>
<textarea id="ru" lang="ru" name="ru" readonly rows="5">{{ $item['ru'] }}</textarea>
<hr>
<div class="row spread"><h2>Report photos</h2>
@if($photos)<button type="button" id="toggle-photos">Deselect all</button>@endif
</div>
@if($photos)
<p class="hint">Checked photos will be public on Rodnik. Click a photo to enlarge it. Uncheck maps, unrelated stops and images you don’t have permission to share.</p>
@if(in_array($item['post'], ['103829','107947','138334','94745'], true))
<p class="notice warn">This post covers multiple sources. Keep only photos of the selected pin.</p>
@endif
<div class="photos">
@foreach($photos as $id=>$src)
<div class="photo">
@if($src)
<button type="button" class="enlarge" aria-label="Enlarge photo {{ $id }}"><img src="{{ $src }}" alt="Telegram photo {{ $id }}"></button>
<label><input name="photos[]" type="checkbox" value="{{ $id }}" @checked(!session()->hasOldInput() || in_array((string)$id,(array)old('photos',[]),true))> Include #{{ $id }}</label>
@else
<p>Photo #{{ $id }} unavailable</p>
@endif
</div>
@endforeach
</div>
<dialog id="photo-dialog"><img alt=""><button type="button">Close photo</button></dialog>
@else
<p class="hint">No photos attached to this draft.</p>
@endif
<div class="preview">
<h2>Public report preview</h2>
<div id="saved-tags"></div>
<hr>
<div class="tag">Full description</div>
<div id="description" data-en="{{ $item['creditEn'] }}" data-ru="{{ $item['creditRu'] }}" data-url="{{ $item['url'] }}"></div>
</div>
<hr>
<p class="hint">Publishes publicly as {{ $reviewer->name }} with the group credit and post link above. Standard Rodnik notifications apply.</p>
<div class="row spread">
<button type="submit" class="primary" @disabled(!$canCreate && !$sources->count())>Add report as {{ $reviewer->name }}</button>
<button type="submit" form="dismiss" name="decision" value="dismiss">Dismiss</button>
</div>
</form>
@endif
</section>
</article>
</main>
<script>
const form=document.querySelector('#publish')
if(form){
 const fields=form.elements
 const description=document.querySelector('#description')
 const photos=[...form.querySelectorAll('input[name="photos[]"]')]
 const toggle=document.querySelector('#toggle-photos')
 const dialog=document.querySelector('#photo-dialog')
 if(dialog){
   form.querySelectorAll('.enlarge').forEach(button=>button.onclick=()=>{
     const image=button.querySelector('img')
     dialog.querySelector('img').src=image.src
     dialog.querySelector('img').alt=image.alt
     dialog.showModal()
   })
   dialog.querySelector('button').onclick=()=>dialog.close()
   toggle.onclick=()=>{
     const select=photos.some(box=>!box.checked)
     photos.forEach(box=>box.checked=select)
     update()
   }
 }
 function update(){
 const missing=fields.state.value==='notfound'
 fields.quality.disabled=missing || fields.state.value==='dry'
 const flags=[...form.querySelectorAll('.row input[type=checkbox]')]
 flags.forEach(box=>box.disabled=missing)
 const tags=[fields.visited_at.value || 'Undated',fields.state.selectedOptions[0].text]
 if(!fields.quality.disabled && fields.quality.value) tags.push(fields.quality.selectedOptions[0].text+' quality')
 flags.filter(box=>box.checked && !box.disabled).forEach(box=>tags.push(box.labels[0].textContent.trim()))
 const count=photos.filter(box=>box.checked).length
 tags.push(count ? count+(count===1?' photo':' photos') : 'No photos')
 if(toggle)toggle.textContent=count===photos.length?'Deselect all':'Select all'
 document.querySelector('#saved-tags').textContent=tags.join(' · ')
 const {en,ru,url}=description.dataset
 description.textContent=[en,fields.en.value.trim(),'',ru,fields.ru.value,'',url].join('\n')
 const create=form.elements.target.value==='new'
 form.querySelector('.primary').textContent=(create?'Create source and add report as ':'Add report as ')+form.dataset.reviewer
 if(form.elements.confirm_new)form.elements.confirm_new.required=create
 }
 form.oninput=update;form.onchange=update;update()
 form.onsubmit=()=>{form.querySelector('.primary').disabled=true}
}
</script>
</body></html>
