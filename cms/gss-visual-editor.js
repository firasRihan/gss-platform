document.addEventListener('DOMContentLoaded', () => {
	const dialog = document.querySelector('#gss-project-trash');
	const projects = document.querySelector('#posts-filter');
	if (!dialog || !projects) return;

	const title = dialog.querySelector('#gss-project-trash-title');
	let pending;
	let confirmingBulk = false;

	function confirmTrash(heading, trigger, confirm) {
		if (dialog.open) return;
		pending = { trigger, confirm };
		dialog.returnValue = '';
		title.textContent = heading;
		dialog.showModal();
	}

	dialog.addEventListener('close', () => {
		const choice = pending;
		pending = undefined;
		if (!choice) return;
		if (dialog.returnValue === 'trash') choice.confirm();
		else choice.trigger?.focus();
	});

	projects.addEventListener('click', event => {
		const button = event.target.closest('button[data-gss-trash-url]');
		if (!button) return;
		const name = button.closest('tr')?.querySelector('.row-title')?.textContent.trim();
		const heading = name ? `Move “${name}” to Trash?` : 'Move this project to Trash?';
		confirmTrash(heading, button, () => window.location.assign(button.dataset.gssTrashUrl));
	});

	projects.addEventListener('submit', event => {
		if (confirmingBulk || event.submitter?.name === 'filter_action') return;
		const top = projects.elements.namedItem('action')?.value;
		const bottom = projects.elements.namedItem('action2')?.value;
		const action = top && top !== '-1' ? top : bottom;
		const selected = projects.querySelectorAll('input[name="post[]"]:checked');
		if (action !== 'trash' || !selected.length) return;

		event.preventDefault();
		const heading = selected.length === 1 ? 'Move this project to Trash?' : `Move ${selected.length} projects to Trash?`;
		const submitter = event.submitter;
		confirmTrash(heading, submitter ?? document.activeElement, () => {
			confirmingBulk = true;
			try {
				projects.requestSubmit(submitter ?? undefined);
			} finally {
				confirmingBulk = false;
			}
		});
	});
});

(() => {
	const editor = document.querySelector('.gss-editor');
	if (!editor) return;
	const origin = editor.dataset.origin;
	const selector = document.querySelector('#gss-entry');
	const frame = document.querySelector('#gss-canvas');
	const save = document.querySelector('#gss-save');
	const discard = document.querySelector('#gss-discard');
	const status = document.querySelector('#gss-editor-status');
	const addSection = document.querySelector('#gss-add-section');
	const publish = document.querySelector('#gss-publish-project');
	const category = document.querySelector('#gss-category');
	const projectFields = document.querySelector('.gss-project-fields');
	const manageJobs = document.querySelector('#gss-manage-jobs');
	const jobsDialog = document.querySelector('#gss-jobs');
	const jobList = jobsDialog.querySelector('#gss-job-list');
	const addJob = jobsDialog.querySelector('#gss-add-job');

	function appendJob(job) {
		const row = jobsDialog.querySelector('template').content.firstElementChild.cloneNode(true);
		row.dataset.id = job.id;
		for (const input of row.querySelectorAll('[name]')) {
			if (input.name === 'open') input.checked = job.open;
			else input.value = job[input.name];
		}
		row.querySelector('button').addEventListener('click', () => {
			row.remove();
			addJob.disabled = false;
			addJob.focus();
		});
		jobList.append(row);
		addJob.disabled = jobList.childElementCount >= 50;
		return row;
	}

	manageJobs?.addEventListener('click', () => {
		jobList.replaceChildren();
		addJob.disabled = false;
		draft.jobs.forEach(appendJob);
		jobsDialog.showModal();
	});
	addJob.addEventListener('click', () => {
		appendJob({ id: crypto.randomUUID(), title: '', location: '', description: '', open: false }).querySelector('input').focus();
	});
	jobsDialog.querySelector('#gss-cancel-jobs').addEventListener('click', () => jobsDialog.close());
	jobsDialog.querySelector('form').addEventListener('submit', event => {
		event.preventDefault();
		draft.jobs = Array.from(jobList.children, row => ({
			id: row.dataset.id,
			title: row.elements.title.value.trim(),
			location: row.elements.location.value.trim(),
			description: row.elements.description.value.trim(),
			open: row.elements.open.checked,
		}));
		jobsDialog.close();
		send();
		controls();
		report('Preview updated. Save changes to store your job listings.');
	});

	let createToken;
	let saved, draft, option, pending;
	let connected = false;
	let photoPicker = null;

	const collections = editor.querySelectorAll('[data-collection]');
	const dialog = editor.querySelector('#gss-collection');
	const rows = dialog.querySelector('.gss-items');
	const add = dialog.querySelector('#gss-item-add');
	const descriptions = {
		locations: ['Add location', 'Use decimal degrees. North and east are positive. Saving updates both maps on the next build. Remove all locations to hide the project from both maps.'],
		certifications: ['Add certification', 'Enter the approved name and details visitors will see when they expand the certification.'],
		gallery: ['Add photos', 'These photos follow the supporting photo on the page. Select several at once. Each needs alternative text.'],
	};
	let collection;
	const rowImages = new WeakMap();
	const scans = new WeakMap();
	function certificateScan(row, image) {
		const holder = document.createElement('div');
		row.append(holder);
		function render(scan) {
			holder.replaceChildren();
			scans.set(row, scan);
			const choose = document.createElement('button');
			choose.type = 'button';
			choose.className = 'button';
			choose.textContent = scan ? 'Replace A4 scan' : 'Add A4 scan';
			choose.onclick = () => {
				if (!window.wp?.media) return;
				const picker = wp.media({ title: 'A4 certificate in portrait or landscape', library: { type: 'image' }, multiple: false });
				dialog.close();
				picker.on('close', () => { if (!dialog.open) dialog.showModal(); });
				picker.on('select', () => {
					const image = picker.state().get('selection').first().toJSON();
					if (!image.alt?.trim() || !['image/jpeg','image/png','image/webp'].includes(image.mime)) {
						window.alert('Choose a JPEG, PNG or WebP scan with alternative text.');
						return;
					}
					render(image);
				});
				picker.open();
			};
			holder.append(choose);
			if (!scan) return;
			const thumbnail = document.createElement('img');
			thumbnail.src = scan.url;
			thumbnail.alt = scan.alt;
			const remove = document.createElement('button');
			remove.type = 'button';
			remove.className = 'button';
			remove.textContent = 'Remove scan';
			remove.onclick = () => render(null);
			holder.prepend(thumbnail);
			holder.append(remove);
		}
		render(image);
	}
	const updateLimit = () => { add.disabled = rows.childElementCount >= (collection === 'gallery' ? 20 : 100); };

	function appendItem(item) {
		const row = document.createElement('fieldset');
		function field(name, text, max) {
			const label = document.createElement('label');
			label.textContent = text;
			const input = document.createElement(name === 'description' ? 'textarea' : 'input');
			input.name = name;
			input.required = true;
			input.value = item[name] ?? '';
			if (max) {
				input.type = 'number';
				input.min = -max;
				input.max = max;
				input.step = 'any';
			} else {
				input.maxLength = name === 'description' ? 5000 : 200;
				if (name === 'description') input.rows = 5;
			}
			label.append(input);
			row.append(label);
		}
		if (collection === 'locations') {
			field('label', 'Location name');
			field('latitude', 'Latitude', 90);
			field('longitude', 'Longitude', 180);
		} else if (collection === 'certifications') {
			field('title', 'Certification name');
			field('description', 'Details');
			certificateScan(row, item.image);
		} else {
			const preview = document.createElement('img');
			preview.src = item.url;
			preview.alt = item.alt;
			rowImages.set(row, item);
			row.append(preview);
			const label = document.createElement('label');
			label.textContent = 'Photo caption';
			const caption = document.createElement('input');
			caption.name = 'caption';
			caption.maxLength = 300;
			caption.placeholder = item.alt;
			caption.value = draft.copy?.['gallery-' + item.id] ?? '';
			label.append(caption);
			row.append(label);
		}
		const actions = document.createElement('div');
		for (const label of ['Move up', 'Move down', 'Remove']) {
			const button = document.createElement('button');
			button.className = 'button';
			button.type = 'button';
			button.textContent = label;
			button.onclick = () => {
				if (label === 'Remove') {
					row.remove();
					updateLimit();
					add.focus();
					return;
				}
				if (label === 'Move up' && row.previousElementSibling) row.previousElementSibling.before(row);
				if (label === 'Move down' && row.nextElementSibling) row.nextElementSibling.after(row);
				button.focus();
			};
			actions.append(button);
		}
		row.append(actions);
		rows.append(row);
		updateLimit();
		return row;
	}

	for (const button of collections) button.onclick = () => {
		collection = button.dataset.collection;
		dialog.querySelector('h2').textContent = button.textContent;
		[add.textContent, dialog.querySelector('p').textContent] = descriptions[collection];
		rows.replaceChildren();
		draft[collection].forEach(appendItem);
		updateLimit();
		dialog.showModal();
	};
	add.onclick = () => {
		if (collection !== 'gallery') {
			appendItem({}).querySelector('input').focus();
			return;
		}
		if (!window.wp?.media) return;
		const picker = wp.media({ title: 'Add supporting photos', library: { type: 'image' }, multiple: 'add', button: { text: 'Add photos' } });
		dialog.close();
		picker.on('close', () => { if (!dialog.open) dialog.showModal(); });
		picker.on('select', () => {
			const selected = picker.state().get('selection').toJSON();
			const used = new Set([draft.images.detail?.id, ...Array.from(rows.children, row => rowImages.get(row).id)]);
			const photos = selected.filter(photo => !used.has(photo.id));
			if (photos.length + rows.childElementCount > 20 || photos.some(photo => !photo.alt?.trim() || !['image/jpeg','image/png','image/webp'].includes(photo.mime))) {
				window.alert('Use up to 20 JPEG, PNG or WebP photos with alternative text.');
				return;
			}
			photos.forEach(({ id, url, mime, width, height, alt }) => appendItem({ id, url, mime, width, height, alt }));
		});
		picker.open();
	};
	dialog.querySelector('#gss-item-cancel').onclick = () => dialog.close();
	dialog.querySelector('form').onsubmit = event => {
		event.preventDefault();
		draft[collection] = Array.from(rows.children, row => {
			if (rowImages.has(row)) {
				const photo = rowImages.get(row);
				const caption = row.elements.caption.value.trim();
				const key = 'gallery-' + photo.id;
				draft.copy ??= {};
				if (caption) draft.copy[key] = caption;
				else delete draft.copy[key];
				return photo;
			}
			const fields = Object.fromEntries(Array.from(row.querySelectorAll('[name]'), input =>
				[input.name, input.type === 'number' ? input.valueAsNumber : input.value.trim()]));
			if (scans.get(row)) fields.image = scans.get(row);
			return fields;
		});
		dialog.close();
		send();
		controls();
		report(collection === 'locations' ? 'Save changes to update both maps on the next build.' : 'Preview updated. Save changes to keep your edits.');
	};

	function report(message, error = false) {
		status.textContent = message;
		status.toggleAttribute('data-error', error);
	}

	function controls() {
		const dirty = !!draft && JSON.stringify(draft) !== JSON.stringify(saved);
		save.disabled = !dirty || !!pending || !connected;
		discard.disabled = !dirty || !!pending;
		selector.disabled = !!pending;
		addSection.hidden = !draft || option?.dataset.project !== '1';
		addSection.disabled = !connected || !!pending || (draft?.sections.length ?? 0) >= 40;
		if (manageJobs) {
			manageJobs.hidden = !Array.isArray(draft?.jobs);
			manageJobs.disabled = !connected || !!pending;
		}
		for (const button of collections) {
			button.hidden = !Array.isArray(draft?.[button.dataset.collection]);
			button.disabled = !!pending || !connected;
		}
		projectFields.hidden = !draft?.project;
		category.disabled = !!pending;
		if (publish) {
			publish.hidden = !saved?.project || saved.status !== 'draft' && saved.status !== 'pending';
			publish.disabled = !!pending || !connected;
		}
		save.textContent = option?.value === 'new-project' ? 'Save draft' : 'Save changes';
	}

	function send(focus = {}) {
		if (connected && draft) frame.contentWindow.postMessage({ kind: 'gss:hydrate', entry: draft, ...focus }, origin);
	}

	async function request(payload) {
		const endpoint = new URL(option.dataset.api, location.origin);
		if (endpoint.origin !== location.origin) throw new Error('The visual editor API must share the WordPress origin.');
		const response = await fetch(endpoint, {
			method: payload ? 'POST' : 'GET',
			headers: { 'X-WP-Nonce': editor.dataset.nonce, 'Content-Type': 'application/json' },
			body: payload && JSON.stringify(payload),
			credentials: 'same-origin',
			redirect: 'error',
			cache: 'no-store',
		});
		const result = await response.json();
		if (!response.ok) throw new Error(result.message || 'The change could not be saved.');
		return result;
	}

	async function openEntry() {
		if (!discard.disabled && !window.confirm('Discard unsaved changes on this entry?')) {
			selector.value = option.value;
			return;
		}
		option = selector.selectedOptions[0];
		connected = false;
		saved = draft = undefined;
		frame.hidden = true;
		if (!option.value) {
			report('Choose a page or project to edit.');
			controls();
			return;
		}
		try {
			report('Loading the website preview…');
			if (option.value === 'new-project') {
				createToken = crypto.randomUUID();
				saved = { title: '', summary: '', locations: [], gallery: [], sections: [], richSections: [], images: {}, figures: [], project: { location: '', scope: '', category: '' } };
			} else {
				pending = request();
				controls();
				saved = await pending;
			}
			draft = structuredClone(saved);
			category.value = draft.project?.category ?? '';
			frame.src = new URL(option.dataset.path + '?gss-edit=1', origin);
			frame.hidden = false;
		} catch (error) {
			report(error.message, true);
		} finally {
			pending = null;
			controls();
		}
	}

	frame.addEventListener('load', () => {
		if (!frame.hidden) frame.contentWindow.postMessage({ kind: 'gss:connect' }, origin);
	});

	function choosePhoto(slot) {
		if (photoPicker || !window.wp?.media) return;
		const editing = draft;
		const multi = slot === 'detail' && Array.isArray(draft.gallery);
		const picker = wp.media({ title: multi ? 'Choose supporting photos' : 'Replace site photo', button: { text: multi ? 'Use photos' : 'Use this photo' }, multiple: multi ? 'add' : false, library: { type: 'image' } });
		photoPicker = picker;
		picker.on('select', async () => {
			if (editing !== draft || pending) return;
			const attachment = picker.state().get('selection').first();
			if (!attachment) return;
			try {
				await attachment.fetch();
			} catch {
				report('The selected photo could not be loaded. Try selecting it again.', true);
				return;
			}
			if (editing !== draft || pending) return;
			const image = attachment.toJSON();
			if (!image.alt?.trim() || !['image/jpeg', 'image/png', 'image/webp'].includes(image.mime)) {
				report('Use a JPEG, PNG or WebP photo with alternative text. You can add alt text in the Media Library.', true);
				return;
			}
			if (multi) {
				const extras = picker.state().get('selection').toJSON().slice(1);
				const gallery = new Map(draft.gallery.map(item => [item.id, item]));
				gallery.delete(image.id);
				for (const item of extras) {
					if (!item.alt?.trim() || !['image/jpeg', 'image/png', 'image/webp'].includes(item.mime)) {
						report('Each supporting photo needs alternative text.', true);
						return;
					}
					gallery.set(item.id, item);
				}
				if (gallery.size > 20) { report('Use up to 20 additional photos.', true); return; }
				draft.gallery = [...gallery.values()];
			}
			draft.images[slot] = { id: image.id, alt: image.alt, url: image.url, mime: image.mime };
			report('Unsaved changes');
			controls();
			send();
		});
		picker.on('escape close', () => { photoPicker = null; });
		picker.open();
	}

	window.addEventListener('message', event => {
		if (event.origin !== origin || event.source !== frame.contentWindow || !draft || frame.hidden) return;
		const { kind, field, value } = event.data ?? {};
		if (kind === 'gss:ready') {
			if (event.data.path !== option.dataset.path) return;
			connected = true;
			report(option.value === 'new-project'
				? 'Add the title, summary, location and scope on the page. Choose a category, then save the draft.'
				: 'Select a pencil to edit the text or change a photo.');
			send();
		}
		if (!connected || pending) return;
		if (kind === 'gss:open-source') {
			const target = Array.from(selector.options).find(item => item.dataset.path === event.data.path);
			if (!target) {
				report('The source page is unavailable or you lack permission to edit it.', true);
				return;
			}
			selector.value = target.value;
			openEntry();
			return;
		}
		if (kind === 'gss:section-add') addTextSection();
		if (kind === 'gss:section-remove') removeTextSection(event.data.index);
		if (kind === 'gss:paragraph-add') addParagraph(event.data.index);
		if (kind === 'gss:figure-add' && (draft.figures?.length ?? 0) < 12) {
			draft.figures ??= [];
			draft.figures.push({ value: '', unit: '', qualifier: '', animate: true });
			send({ focusFigure: draft.figures.length - 1 });
			report('Unsaved changes');
		}
		const index = event.data.index;
		const figure = Number.isInteger(index) ? draft.figures?.[index] : undefined;
		if (kind === 'gss:figure-remove' && figure) {
			draft.figures.splice(index, 1);
			send();
			report('Unsaved changes');
		}
		if (kind === 'gss:figure-input' && figure) {
			if (field === 'animate' && typeof value === 'boolean') figure.animate = value;
			if (['value', 'unit', 'qualifier'].includes(field) && typeof value === 'string') figure[field] = value;
			report('Unsaved changes');
		}
		if (kind === 'gss:photo' && ['main', 'detail', 'sorting', 'materials', 'direction'].includes(field)) choosePhoto(field);
		if (kind === 'gss:text' && typeof value === 'string') {
			if (typeof field === 'string' && /^copy:[a-z][a-z0-9_-]{0,119}$/i.test(field)) {
				draft.copy ??= {};
				const key = field.slice(5);
				if (value.trim()) draft.copy[key] = value.trim();
				else delete draft.copy[key];
			}
			if (draft.social && /^social:(linkedin|instagram|facebook)$/.test(field)) {
				const network = field.slice(7);
				if (value.trim()) draft.social[network] = value.trim();
				else delete draft.social[network];
			}
			if (field === 'title' || field === 'summary') draft[field] = value;
			if (field === 'supportingCaption' && option.dataset.project === '1') draft.supportingCaption = value;
			if (draft.project && (field === 'location' || field === 'scope')) draft.project[field] = value;
			const position = typeof field === 'string' && /^section:(\d+):(\d+)$/.exec(field);
			if (position && draft.sections[position[1]]?.[position[2]] !== undefined) {
				draft.sections[position[1]][position[2]] = value;
				if (Number(position[2]) > 0 && typeof event.data.html === 'string' && draft.richSections?.[position[1]]) {
					draft.richSections[position[1]][position[2]] = event.data.html;
				}
			}
			report('Unsaved changes');
		}
		controls();
	});

	discard.addEventListener('click', () => {
		draft = structuredClone(saved);
		category.value = draft.project?.category ?? '';
		send();
		report('Unsaved changes discarded.');
		controls();
	});

	category.addEventListener('change', () => {
		if (!draft?.project) return;
		draft.project.category = category.value;
		report('Unsaved changes');
		controls();
	});

	function addTextSection() {
		if (draft.sections.length >= 40) return;
		draft.sections.push(['', '']);
		draft.richSections?.push(['', '']);
		send({ focusText: `section:${draft.sections.length - 1}:0` });
		report('Add a heading and paragraph to the new section.');
		controls();
	}

	function removeTextSection(index) {
		if (!Number.isInteger(index) || !draft.sections[index]) return;
		draft.sections.splice(index, 1);
		draft.richSections?.splice(index, 1);
		send();
		report('Unsaved changes');
	}

	function addParagraph(index) {
		if (!Number.isInteger(index) || !draft.sections[index] || draft.sections[index].length >= 21) return;
		draft.sections[index].push('');
		draft.richSections?.[index]?.push('');
		send({ focusText: `section:${index}:${draft.sections[index].length - 1}` });
		report('Unsaved changes');
	}

	addSection.addEventListener('click', addTextSection);

	function selectCreatedProject(result) {
		const group = [...selector.querySelectorAll('optgroup')].find(item => item.label === 'Projects');
		const item = new Option(result.entry.title, String(result.id));
		item.dataset.path = result.path;
		item.dataset.api = result.api;
		item.dataset.project = '1';
		group.append(item);
		selector.value = item.value;
		option = item;
		const editorUrl = new URL(location.href);
		editorUrl.searchParams.delete('new-project');
		editorUrl.searchParams.set('entry', item.value);
		history.replaceState(null, '', editorUrl);
		connected = false;
		frame.src = new URL(item.dataset.path + '?gss-edit=1', origin);
	}

	async function saveEntry(publishProject = false) {
		const creating = option.value === 'new-project';
		try {
			report('Saving changes…');
			const images = Object.fromEntries(Object.entries(draft.images).map(([slot, image]) => [slot, image.id]));
			const sections = draft.sections.filter(parts => parts.some(part => part.trim()));
			const figures = draft.figures?.filter(figure => figure.value !== '' || figure.unit.trim() || figure.qualifier.trim());
			const richSections = draft.richSections?.filter((_, index) => draft.sections[index].some(part => part.trim()));
			const certifications = draft.certifications?.map(({ title, description, image }) => ({ title, description, image: image?.id }));
			pending = request({ ...draft, certifications, gallery: draft.gallery?.map(image => image.id), images, sections, figures, richSections, ...(creating ? { createToken } : {}), publish: publishProject });
			controls();
			const result = await pending;
			saved = creating ? result.entry : result;
			draft = structuredClone(saved);
			if (creating) selectCreatedProject(result);
			else if (option.dataset.project === '1') option.textContent = saved.title;
			send();
			report(publishProject ? 'Project published in WordPress.' : creating ? 'Project saved as a draft.' : 'Saved to WordPress.');
		} catch (error) {
			report(error.message, true);
		} finally {
			pending = null;
			controls();
		}
	}

	save.addEventListener('click', () => saveEntry());
	publish?.addEventListener('click', () => {
		if (window.confirm('Publish this project in WordPress? The website updates on the next build and deployment.')) saveEntry(true);
	});

	window.addEventListener('beforeunload', event => {
		if (draft && JSON.stringify(draft) !== JSON.stringify(saved)) event.preventDefault();
	});
	selector.addEventListener('change', openEntry);
	if (selector.value) openEntry();
})();
