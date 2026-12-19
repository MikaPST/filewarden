/* FileWarden first installation and storage review. */
(() => {
	'use strict';
	const cfg = window.fwSetup;
	const root = document.querySelector('#fwsetup');
	const main = root.querySelector('main');
	const dialog = root.querySelector('dialog');
	const errorBox = root.querySelector('#fwsetup-error');
	const s = Object.assign({}, cfg.initial, cfg.draft || {});
	if (cfg.locked) Object.assign(s, {store:'custom', path:cfg.initial.path});
	// Empty PHP maps are serialized as arrays. Keep keyed updates when resuming a draft.
	s.routes = { ...s.routes };
	s.rights = { ...s.rights };
	s.verified = false;
	let busy = false, edit = false, tuned = false, directory;
	let applyIssue = null, prerequisiteIssue = null, checkingPrerequisites = false, prerequisitesVerified = false;
	let conversionPanel = null, conversionBusy = false;
	const conversionTemplate = root.querySelector('#fwsetup-conversion-template');
	const t = key => cfg.labels[key] || key;
	const titles = [t("Installation"),t("Storage"),t("Features"),t("Permissions"),t("File formats"),t("Protection"),t("Notifications"),t("Summary")];
	const stepHints = ["Choose the installation mode.", "Choose where to store files.", "Enable site features.", "Assign permissions by role.", "Choose accepted files.", "Limit repeated attempts.", "Choose events to report.", "Review and apply your choices."].map(t);
	const sectionIcons = ["brand","folder-lock","layout-grid","users","files","shield-check","bell"];
	const sectionSteps = {installation:0, storage:1, formats:4, protection:5, notifications:6};
	const questions = [t("How would you like to use FileWarden?"), t("Where would you like to store your documents?"), t("Which features should appear on this site?"), t("Who can use Send and Receive?"), t("Which file types should be accepted?"), t("Protection against repeated attempts"), t("How would you like to receive notifications?"), t("Review configuration")];
	const features = {library:[t("Library"),t("Organize site documents into folders and choose who can read them."),'library-big'],publication:[t("Publication"),t("Display a library folder on a WordPress page. Visitors see the documents they can access."),'code'],send:['Send',t("Share a file or text using a temporary link. You can add a password and limit the number of visits."),'send'],receive:['Receive',t("Invite someone to send files through a private deposit link. Choose its capacity and the number of files accepted."),'inbox']};
	const grants = {send:t("Share a personal file or text"),send_library:t("Share an accessible library document"),receive:t("Create and manage own Receive deposits")};
	const esc = value => String(value ?? '').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
	const icon = name => name === 'email'
        ? '<span aria-hidden="true" class="dashicons dashicons-email"></span>'
        : '<span aria-hidden="true" class="setup-icon" style="--symbol:url(&quot;'+esc(cfg.assets+(name==='brand'?'branding/filewarden-menu-bouclier-cadenas.svg':'icons/'+name+'.svg'))+'&quot;)"></span>';
	const button = (action,label,cls='',disabled=false,symbol='') => '<button type="button" class="'+cls+'" data-act="'+esc(action)+'"'+(disabled?' disabled':'')+'>'+(symbol?icon(symbol):'')+esc(label)+'</button>';
	const check = (key,label,on,disabled=false) => '<label class="check"><input type="checkbox" data-key="'+esc(key)+'"'+(on?' checked':'')+(disabled?' disabled':'')+'>'+esc(label)+'</label>';
	const field = (key,label,value,extra='') => '<label class="field">'+esc(label)+'<input data-key="'+key+'" value="'+esc(value)+'" '+extra+'></label>';
	const card = (key,label,desc,symbol,pill,selected,disabled=false) => '<button class="choice" data-act="'+key+'" aria-pressed="'+selected+'"'+(disabled?' disabled':'')+'><span class="symbol">'+icon(symbol)+'</span><strong>'+esc(label)+'</strong>'+(pill?'<span class="pill '+(key==='server'?'muted':'recommended')+'">'+esc(pill)+'</span>':'')+'<small>'+esc(desc)+'</small></button>';
	const warning = '<div class="warn"><strong>'+t("Unencrypted storage")+'</strong><br>'+t("Anyone with access to the folder or its backup will be able to read new files.")+'</div>';
	const steps = () => s.use.includes('send') || s.use.includes('receive') ? [0,1,2,3,4,5,6,7] : [0,1,2,4,5,7];
	const activeGrants = () => Object.keys(grants).filter(g=>s.use.includes(g==='receive'?'receive':'send'));
	const events = () => Object.keys(cfg.events).filter(k=>s.use.includes(k.split('.')[0]));
	const members = g => Object.keys(cfg.roles).filter(r=>s.rights[r]?.includes(g)).map(r=>cfg.roles[r]).join(', ') || t("No roles");
	const toggle = (items,key,on) => on ? [...new Set([...items,key])] : items.filter(k=>k!==key);
	const valid = () => s.step===0 ? s.mode : s.step===1 ? !checkingPrerequisites&&!prerequisiteIssue&&(s.store==='managed'||s.verified) : true;
	const report = msg => {errorBox.hidden=!msg;errorBox.textContent=msg; if(msg)errorBox.scrollIntoView({block:'nearest'});};
	async function api(op,data={}) {
		const response = await fetch(window.ajaxurl,{method:'POST',credentials:'same-origin',body:new URLSearchParams({action:'filewarden_setup',nonce:cfg.nonce,op,data:JSON.stringify(data)})});
		const result = await response.json();
		if(!response.ok || !result.success) {
			const feedback = result.data;
			const message = typeof feedback==='string' ? feedback : feedback?.message;
			throw Object.assign(new Error(message || t("The operation could not be completed.")), {feedback});
		}
		return result.data;
	}
	function issueFrom(error, fallback) {
		const feedback = error.feedback;
		if (!feedback || typeof feedback.message!=='string') return {step:null, message:t(fallback)};
		return {
			step:Object.hasOwn(sectionSteps, feedback.section) ? sectionSteps[feedback.section] : null,
			message:feedback.message, title:feedback.title, field:feedback.field, diagnostic:feedback.diagnostic===true,
			conversion:conversionTemplate && typeof globalThis.filewardenMountWordPressTables==='function' && feedback.conversion?.options
				? feedback.conversion : null
		};
	}
	const diagnosticLink = (secondary=false) => '<a class="'+(secondary?'setup-diagnostic-secondary':'setup-diagnostic')+'" href="'+esc(cfg.diagnostic)+'" target="_blank" rel="noopener">'+icon('stethoscope')+esc(t("Open Diagnostics"))+'</a>';
	function issuePanel(heading, message, action='', id='fwsetup-issue') {
		return '<div class="setup-issue" id="'+id+'" role="alert" tabindex="-1">'+icon('triangle-alert')+'<div><strong>'+esc(heading)+'</strong><p>'+esc(message)+'</p>'+action+'</div></div>';
	}
	function failureSummary() {
		if (!applyIssue) return '';
		const step = applyIssue.step;
		const detail = step===null
			? [applyIssue.title, applyIssue.message].filter(Boolean).join(' — ')
			: t("Check the highlighted section below. Your choices are still available.");
		const actions = applyIssue.conversion
			? '<div class="setup-issue-actions">'+button('database',t("Prepare conversion to InnoDB"),'primary',false,'rotate-ccw')+diagnosticLink(true)+'</div>'
			: step===null&&applyIssue.diagnostic?diagnosticLink():'';
		return issuePanel(t("Configuration could not be applied"),detail,actions);
	}
	function prerequisitePanel() {
		if (checkingPrerequisites) return '<p class="note" role="status">'+esc(t("Checking database prerequisites…"))+'</p>';
		if (prerequisitesVerified) return '<p class="setup-prerequisites-ok" role="status" tabindex="-1">'+icon('circle-check')+esc(t("Database prerequisites verified"))+'</p>';
		if (!prerequisiteIssue) return '';
		const prepare = prerequisiteIssue.conversion
			? '<button type="button" class="primary" data-act="table-conversion" aria-controls="fwsetup-conversion" aria-expanded="'+Boolean(conversionPanel)+'">'+icon('rotate-ccw')+esc(t("Prepare conversion to InnoDB"))+'</button>'
			: '';
		return issuePanel(
			prerequisiteIssue.title || t("Database prerequisites"),
			prerequisiteIssue.message,
			'<div class="setup-issue-actions">'+prepare+(prerequisiteIssue.diagnostic?diagnosticLink(Boolean(prepare)):'')+button('preflight',t("Check again"))+'</div>',
			'fwsetup-prerequisites'
		);
	}
	async function checkPrerequisites() {
		checkingPrerequisites = true;
		prerequisiteIssue = null;
		prerequisitesVerified = false;
		conversionPanel = null;
		render();
		try {
			await api('preflight');
			prerequisitesVerified = true;
			if (applyIssue?.conversion) applyIssue=null;
		} catch (error) {
			prerequisiteIssue = issueFrom(error, "Could not verify the database prerequisites. Check your connection and try again.");
		} finally {
			checkingPrerequisites = false;
			render();
			main.querySelector(prerequisiteIssue?'#fwsetup-prerequisites':'.setup-prerequisites-ok')?.focus();
		}
	}
	function conversionActivity(active) {
		conversionBusy = active;
		for (const section of main.children) {
			if (section.id!=='fwsetup-conversion') section.inert=active;
		}
	}
	async function toggleConversion() {
		if (!prerequisiteIssue?.conversion) return;
		if (conversionPanel) {
			conversionPanel=null;
			render();
			main.querySelector('[data-act="table-conversion"]').focus();
			return;
		}
		await api('draft',s);
		conversionPanel=conversionTemplate.content.firstElementChild.cloneNode(true);
		globalThis.filewardenMountWordPressTables(conversionPanel, {
			engines:prerequisiteIssue.conversion,
			onBusy:conversionActivity,
			onComplete:checkPrerequisites
		});
		render();
		conversionPanel.focus();
	}
	function summary(i) {
		return [t("FileWarden WordPress"),(s.store==='managed'?t("Managed by FileWarden"):s.path)+' · '+(s.clear?t("Unencrypted storage"):t("Encryption enabled")),
			s.use.map(k=>features[k][0]).join(', ')||t("All feature menus hidden"),activeGrants().map(g=>grants[g]+' — '+members(g)).join(' · '),
			s.formats?t("Additional formats allowed"):t("Default file type restrictions"),s.guard.enabled?policy():t("Protection disabled")][i];
	}
	function policy() {return t("After")+' '+s.guard.limit+' '+t("failures in")+' '+s.guard.window+' '+t("min, access is blocked for")+' '+s.guard.duration+' min.';}
	function channel(key,label) {
		const mail = key === 'email';
		const title = mail ? t("Email notifications") : 'Webhook';
		const description = mail ? t("Receive an email when a selected event occurs.") : t("Send selected events to an external service.");
		const legend = mail ? t("Events to report by email") : t("Events to send to the webhook");
		let body = check(key,label,s[key])+'<p>'+esc(description)+'</p>';
		if (!mail) body += field('url',t("Destination URL (HTTPS)"),s.url,'type="url" '+(s.webhook?'required':'disabled'));
		if (s[key]) {
			body += '<fieldset><legend>'+esc(legend)+'</legend>'+events().map(e=>check(key+'|'+e,cfg.events[e],(s.routes[e]||[]).includes(key))).join('')+'</fieldset>';
			if (mail) body += '<div class="test-email"><span>'+esc(t("Test recipient ·"))+' '+esc(cfg.email)+'</span>'+button('test',t("Send me a test email"),'primary',false,'email')+'</div>';
		}
		return '<section class="channel" aria-labelledby="heading-'+key+'"><h3 id="heading-'+key+'">'+icon(mail?'email':'chain')+esc(title)+(mail?'':'<small class="pill recommended">'+esc(t("Optional channel"))+'</small>')+'</h3><div class="channel-box">'+body+'</div></section>';
	}
	function reviewSection(i) {
		let details = '';
		if (i===6) {
			for (const key of ['email','webhook']) {
				const names = events().filter(e=>(s.routes[e]||[]).includes(key)).map(e=>cfg.events[e]);
				const value = s[key] ? names.join(', ') || t("No events selected") : t("Channel disabled");
				details += '<small class="route">'+icon(key==='email'?'email':'chain')+esc(key==='email'?t("Email"):'Webhook')+' · '+esc(value)+'</small>';
			}
		} else details='<small>'+esc(summary(i))+'</small>';
		const issue = applyIssue?.step===i ? applyIssue : null;
		const badge = issue?'<span class="issue-badge">'+esc(t("Needs attention"))+'</span>':'';
		const reason = issue?'<div class="issue-reason">'+(issue.title?'<strong>'+esc(issue.title)+'</strong>':'')+'<p>'+esc(issue.message)+'</p></div>':'';
		return '<div class="review'+(issue?' review-issue':'')+'">'+icon(sectionIcons[i])+'<div class="review-info"><strong>'+esc(titles[i])+'</strong>'+badge+details+reason+'</div>'+button('edit'+i,t("Edit"))+'</div>';
	}
	function progress(finished=false) {
		const flow=steps(),current=flow.indexOf(s.step);
		root.querySelector('nav').innerHTML='<ol>'+flow.map((n,j)=>{
			const done=finished || j<current, active=!finished && j===current;
			const issue=!finished&&applyIssue?.step===n;
			const marker=issue?'<b aria-hidden="true">!</b>':done?'<b aria-label="'+esc(t("Completed step"))+'">✓</b>':'<b>'+(j+1)+'</b>';
			const state=(active?'active ':'')+(issue?'step-issue':done?'completed':'');
			return '<li class="'+state+'"'+(active?' aria-current="step"':'')+'>'+marker+'<span>'+esc(titles[n])+'<small>'+esc(issue?t("Needs attention"):stepHints[n])+'</small></span></li>';
		}).join('')+'</ol>';
	}
	function screen() {
		switch(s.step) {
		case 0:return '<p>'+t("Choose how this WordPress site will manage your documents.")+'</p><div class="grid">'+card('auto',t("FileWarden WordPress"),t("FileWarden runs independently on your WordPress site. Your library, Send links and Receive deposits are hosted on this site."),'brand',t("Default"),s.mode)+card('server','FileWarden Server',t("Connect this site to a remote FileWarden server for centralized document management."),'server',t("Currently unavailable"),false,true)+'</div>';
		case 1:return '<div class="grid">'+card('managed',t("Managed by FileWarden"),t("FileWarden prepares and protects the folder. Recommended for shared hosting."),'folder-lock',t("Recommended"),s.store==='managed',cfg.locked)+card('custom',t("Custom private folder"),t("Choose a folder outside the web root. Your host may restrict the available locations."),'folder-open','',s.store==='custom')+'</div>'+(s.store==='custom'?field('path',t("Folder path"),s.path,cfg.locked?'readonly':'')+(cfg.locked?'<p>'+t("Path configured in wp-config.php.")+'</p>':button('browse',t("Browse server")))+' '+button('verify',t("Verify path"),'primary',false,'folder-check')+'<span data-path-status role="status" class="path-status">'+(s.verified?icon('circle-check')+t("Folder verified"):'')+'</span>'+'<details '+(s.clear?'open':'')+'><summary>'+t("Advanced options")+'</summary>'+check('clear',t("Disable encryption for new files"),s.clear)+'</details>':'')+(s.clear?warning:'<div class="note encryption">'+icon('lock-keyhole')+'<span>'+t("Encryption is enabled by default in both locations.")+'</span></div>');
		case 2:return '<p>'+t("These choices control the menu for the whole site. You can change them later in Settings.")+'</p>'+Object.entries(features).map(([k,[name,desc,symbol]])=>'<label class="tile">'+icon(symbol)+'<span><strong>'+name+'</strong><small>'+desc+'</small></span><input type="checkbox" data-key="use|'+k+'" '+(s.use.includes(k)?'checked':'')+'></label>').join('');
		case 3:return '<p>'+t("Individual exceptions can be configured under Roles and access.")+'</p>'+activeGrants().map(g=>'<details><summary>'+grants[g]+'<small style="display:block">'+esc(members(g))+'</small></summary>'+Object.entries(cfg.roles).map(([r,n])=>check('role|'+g+'|'+r,n,s.rights[r]?.includes(g),r==='administrator'||(g==='send_library'&&!s.rights[r]?.includes('send')))).join('')+'</details>').join('');
		case 4:return '<p>'+t("Accepted file extensions") + '</p><p class="note">' + esc(cfg.formats.join(", ").toUpperCase())+'</p>'+check('formats',t("Allow additional file types"),s.formats)+(s.formats?'<div class="warn">'+t("Additional formats are enabled. Files may contain scripts or macros.")+'</div>':'');
		case 5:return '<p>'+t("After repeated failed attempts from the same IP address, FileWarden temporarily blocks further attempts from that address. This protects documents, Send links and Receive deposits.")+'</p><span class="pill recommended" data-selected="'+s.guard.enabled+'">'+t("Recommended protection")+'</span>'+check('guard',t("Enable temporary IP blocking"),s.guard.enabled)+(s.guard.enabled?check('tune',t("Customize parameters"),tuned):'')+((s.guard.enabled&&tuned)||applyIssue?.step===5?'<div class="nums">'+Object.entries({limit:t("Blocking threshold"),window:t("Observation window (min)"),duration:t("Block duration (min)")}).map(([k,n])=>field(k,n,s.guard[k],'type="number" min="1" max="'+(k==='limit'?100:1440)+'" required')).join('')+'</div>':'')+(s.guard.enabled?'<p class="note" data-policy>'+esc(policy())+'</p>':'');
		case 6:return channel('email',t("Enable email notifications"))+channel('webhook',t("Configure a webhook"));
		case 7:return steps().filter(i=>i<7).map(reviewSection).join('')+(s.clear?warning:'');
		}
	}
	function render() {
		const flow=steps(),i=flow.indexOf(s.step);
		progress();
		const issue = applyIssue?.step===s.step ? applyIssue : null;
		const notice = s.step===7?failureSummary():issue
			? issuePanel(issue.title||t("Needs attention"),issue.message,issue.diagnostic?diagnosticLink():'')
			: '';
		const prerequisites=s.step===1?prerequisitePanel()+'<div id="fwsetup-conversion"></div>':'';
		main.innerHTML='<small>'+t("Step")+' '+(i+1)+' '+t("of")+' '+flow.length+'</small><h2 tabindex="-1">'+questions[s.step]+'</h2>'+prerequisites+notice+screen()+'<footer>'+button('pause',t("Exit and resume later"),'quiet')+'<div class="actions">'+(i?button('back',t("Previous")):'')+button('next',s.step===7?t("Apply configuration"):edit?t("Return to summary"):t("Next"),'primary',!valid())+'</div></footer>';
		if (s.step===1 && conversionPanel) main.querySelector('#fwsetup-conversion').append(conversionPanel);
		const field = issue?.field && main.querySelector('[data-key="'+CSS.escape(issue.field)+'"]');
		if (field) {
			field.setAttribute('aria-invalid','true');
			field.setAttribute('aria-describedby','fwsetup-issue');
		}
	}
	function ask(title,body,yes,storage=false) {
		return new Promise(resolve=>{
			const heading='<h2 id="fw-confirm-title">'+esc(title)+'</h2>';
			const close='<button type="submit" form="fw-confirm-actions" value="cancel" class="button fw-modal-close" aria-label="'+esc(cfg.closeLabel)+'">×</button>';
			dialog.classList.toggle('storage-confirm',storage);
			dialog.setAttribute('aria-labelledby','fw-confirm-title');
			dialog.innerHTML=(storage?'<div class="confirm-heading">'+heading+close+'</div>':heading)+'<p>'+esc(body)+'</p><form id="fw-confirm-actions" method="dialog" class="actions"><button value="cancel" autofocus>'+esc(t("Cancel"))+'</button><button class="'+(storage?'button fw-button-danger':'danger')+'" value="yes">'+esc(yes)+'</button></form>';

			dialog.returnValue='cancel';
			dialog.addEventListener('close',()=>{dialog.classList.remove('storage-confirm');dialog.removeAttribute('aria-labelledby');resolve(dialog.returnValue==='yes');},{once:true});
			dialog.showModal();
		});
	}
	async function browse(dir='',name) {
		directory=await api(name===undefined?'browse':'mkdir',{dir,name});
		const current=directory.dir.replaceAll('\\','/'),base=directory.base.replaceAll('\\','/');
		const parts = current.slice(base.length).split('/').filter(Boolean);
		const trail = [{path:base, label:t("My hosting space")}];
		for (const part of parts) {
			const parent = trail[trail.length - 1].path.replace(/\/$/, '');
			trail.push({path:parent+'/'+part,label:part});
		}
		const crumbs = trail.map((item,i)=>i===trail.length-1
			? '<strong aria-current="location">'+esc(item.label)+'</strong>'
			: button('dir|'+item.path,item.label,'crumb'));
		const folders = directory.folders.map(n=>button('dir|'+current.replace(/\/$/,'')+'/'+n,n,'folder-entry',false,'folder')).join('');
		dialog.innerHTML='<h2>'+t("Browse server")+'</h2><div class="crumbs">'+crumbs.join('<span aria-hidden="true">›</span>')+'</div><p>'+esc(current)+'</p>'
			+button('newfolder',t("New folder"),'primary',false,'folder-plus')
			+'<div data-new hidden>'+field('foldername',t("Folder name"),'')+button('mkdir',t("Create folder"),'primary',false,'folder-plus')+'</div>'
			+'<div class="folders">'+folders+'</div><p role="alert"></p><div class="actions">'+button('close',t("Cancel"))+button('choose',t("Choose this folder"),'primary')+'</div>';
		if(!dialog.open)dialog.showModal();
	}
	root.addEventListener('input',e=>{
		const k=e.target.dataset.key;
		if(k==='path'){s.path=e.target.value;s.verified=false;main.querySelector('[data-path-status]').replaceChildren();s.clear=false;s.clearConfirmed=false;const clear=main.querySelector('[data-key=clear]');if(clear)clear.checked=false;main.querySelector('[data-act=next]').disabled=true;}
		if(k==='url')s.url=e.target.value;
		if(['limit','window','duration'].includes(k)){s.guard[k]=Number(e.target.value);const preview=main.querySelector('[data-policy]');if(preview)preview.textContent=policy();}
	});
	root.addEventListener('change',async e=>{
		if(e.target.type!=='checkbox'||!e.target.dataset.key)return;
		const [k,a,b]=e.target.dataset.key.split('|'),on=e.target.checked;
		if(k==='clear'&&on){s.clearConfirmed=await ask(t("Allow unencrypted storage?"),t("Anyone with storage access will be able to read the files and their backups."),t("Confirm unencrypted storage"),true);s.clear=s.clearConfirmed;}
		else if(k==='formats'&&on){s.formats=await ask(t("Allow more file types?"),t("Files containing macros or active content can put recipients at risk."),t("Allow additional formats"));s.formatsConfirmed=s.formats;}
		else if(k==='use')s.use=toggle(s.use,a,on);
		else if(k==='role'){s.rights[b]=toggle(s.rights[b]||[],a,on);if(a==='send'&&!on)s.rights[b]=toggle(s.rights[b],'send_library',false);}
		else if(a)s.routes[a]=toggle(s.routes[a]||[],k,on);
		else if(k==='guard')s.guard.enabled=on;
		else if(k==='tune')tuned=on;
		else s[k]=on;
		render();
		if(k==='role'){const details=Array.from(main.querySelectorAll('details')).find(d=>d.querySelector('[data-key="'+CSS.escape(e.target.dataset.key)+'"]'));if(details)details.open=true;}
	});
	async function review() {
		const count=await api('count');
		main.innerHTML='<h2>'+t("Review storage")+'</h2><p>'+count+' '+t("unencrypted file(s).")+'</p><p>'+t("Conversion preserves links and verifies each file before removing its unencrypted copy.")+'</p>'+button('migrate',t("Encrypt remaining files"),'primary',!count)+' '+button('exit',t("Exit"));
	}
	root.addEventListener('click',async e=>{
		const el=e.target.closest('[data-act]');if(!el||busy||conversionBusy)return;
		const k=el.dataset.act;busy=true;root.setAttribute('aria-busy','true');report('');
		try{
			if(k==='preflight'){await checkPrerequisites();return;}
			if(k==='table-conversion'){await toggleConversion();return;}
			if(k==='database'){s.step=1;edit=true;await checkPrerequisites();return;}
			if(k==='browse'||k.startsWith('dir|')){await browse(k==='browse'?'':k.slice(4));return;}
			if(k==='newfolder'){el.hidden=true;dialog.querySelector('[data-new]').hidden=false;dialog.querySelector('input').focus();return;}
			if(k==='mkdir'){await browse(directory.dir,dialog.querySelector('input').value);return;}
			if(k==='choose'){if(s.path!==directory.dir){s.clear=false;s.clearConfirmed=false;}s.path=await api('verify',{path:directory.dir});s.verified=true;dialog.close();}
			if(k==='close'){dialog.close();return;}
			if(k==='exit'){location.assign(cfg.settings);return;}
			if(k==='migrate'){el.disabled=true;let left;do {left=await api('migrate');main.querySelector('p').textContent=left+' '+t("file(s) remaining.");}while(left);await review();return;}
			if(k==='pause'){await api('draft',s);location.assign(cfg.settings);return;}
			if(k==='auto')s.mode=true;
			if(k==='managed'||k==='custom'){if(k!==s.store){s.clear=false;s.verified=false;if(applyIssue?.step===1)applyIssue=null;}s.store=k;}
			if(k==='verify'){const path=s.path;
				s.verified=false;
				main.querySelector('[data-path-status]').replaceChildren();
				main.querySelector('[data-act=next]').disabled=true;
				await api('verify',{path});
				if(s.path!==path)return;
				s.verified=true;}
			if(k==='test'){await api('email');el.textContent=t("Test email submitted to WordPress");return;}
			if(k.startsWith('edit')){
				s.step=Number(k.slice(4));edit=true;
				if(applyIssue?.step===s.step){
					if(applyIssue.field==='path')s.verified=false;
					render();
					const field=main.querySelector('[aria-invalid="true"]');
					if(field?.closest('details'))field.closest('details').open=true;
					(field&&!field.readOnly?field:main.querySelector('#fwsetup-issue')).focus();
					return;
				}
			}
			if(k==='back'){s.step=steps()[steps().indexOf(s.step)-1];edit=false;conversionPanel=null;}
			if(k==='next'){
				for(const input of main.querySelectorAll('input'))if(!input.reportValidity())return;
				if(!valid())return;
				if(s.step===7){
					if(s.clear){s.finalConfirmed=await ask(t("Apply unencrypted storage?"),t("New documents will be readable on disk. A warning will remain visible in Settings."),t("Confirm and apply"),true);if(!s.finalConfirmed)return;s.clearConfirmed=true;}
					try {
						await api('apply',s);
					} catch (error) {
						applyIssue = issueFrom(error, "The server response could not be verified. Your choices are still available.");
						if (!steps().includes(applyIssue.step)) applyIssue.step=null;
						render();
						main.querySelector('#fwsetup-issue').focus();
						return;
					}
					applyIssue=null;
					progress(true);
					main.innerHTML='<div class="finish"><span class="success-mark" aria-hidden="true">✓</span><h2>'+t("Configuration applied")+'</h2><p>'+t("Your FileWarden settings have been saved for this site.")+'</p>'+(s.clear?warning:'')+button('exit',t("Exit setup wizard"),'primary')+'</div>';return;
				}
				s.step=edit?7:steps()[steps().indexOf(s.step)+1];edit=false;
				await api('draft',s);
				if(s.step===1){await checkPrerequisites();return;}
			}
			render();
		}catch(err){if(dialog.open&&dialog.querySelector('[role=alert]'))dialog.querySelector('[role=alert]').textContent=err.message;else if(k==='verify'){
				const status=main.querySelector('[data-path-status]');
				status.classList.add('invalid');
				status.textContent=err.message;
			}else report(err.message);if(k==='migrate')el.disabled=false;}
		finally{busy=false;root.removeAttribute("aria-busy");}
	});
	if(cfg.review)review().catch(e=>report(e.message));else if(s.step===1)checkPrerequisites();else render();
})();
