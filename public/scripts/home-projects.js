(() => {
  const note = document.querySelector('[data-home-project-note]');
  const feature = document.querySelector('[data-home-project-feature]');
  const cards = document.querySelector('[data-home-project-cards]');
  const projects = [...document.querySelectorAll('template[data-home-project]')];
  if (!note || !feature || !cards || projects.length < 4) return;

  const storageKey = 'gss-home-projects';
  let previous = [];
  try {
    previous = (sessionStorage.getItem(storageKey) ?? '').split(',');
  } catch {
    // The shuffle still works when browser storage is unavailable.
  }

  for (let index = projects.length - 1; index > 0; index--) {
    const swap = Math.floor(Math.random() * (index + 1));
    [projects[index], projects[swap]] = [projects[swap], projects[index]];
  }

  function chooseProject(previousKey) {
    const index = projects.findIndex(project => project.dataset.homeProject !== previousKey);
    return projects.splice(Math.max(index, 0), 1)[0];
  }

  const noteProject = chooseProject(previous[0]);
  const featuredProject = chooseProject(previous[1]);
  note.href = noteProject.dataset.projectUrl;
  note.querySelector('strong').textContent = noteProject.dataset.noteTitle;
  note.querySelector('span').textContent = noteProject.dataset.noteDetail;
  feature.replaceChildren(featuredProject.content.firstElementChild.cloneNode(true));
  cards.replaceChildren(...projects.slice(0, 2).map(project => project.content.lastElementChild.cloneNode(true)));

  try {
    sessionStorage.setItem(storageKey, [noteProject.dataset.homeProject, featuredProject.dataset.homeProject].join(','));
  } catch {
    // The current selection is already visible.
  }
})();
