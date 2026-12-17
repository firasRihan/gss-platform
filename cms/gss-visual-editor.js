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
				saved = { title: '', summary: '', sections: [], richSections: [], images: {}, figures: [], project: { location: '', scope: '', category: '' } };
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
		const picker = wp.media({ title: 'Replace site photo', button: { text: 'Use this photo' }, multiple: false, library: { type: 'image' } });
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
		if (kind === 'gss:photo' && ['main', 'detail'].includes(field)) choosePhoto(field);
		if (kind === 'gss:text' && typeof value === 'string') {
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
			pending = request({ ...draft, images, sections, figures, richSections, ...(creating ? { createToken } : {}), publish: publishProject });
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
