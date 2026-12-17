import type { ProjectFigure, projects } from './site';

type ProjectKey = (typeof projects)[number]['key'];

type CaseDetails = {
  figures: ProjectFigure[];
  photo: { key: string; width: number; height: number; alt: string; caption: string };
  related: [ProjectKey, ProjectKey];
};

export const projectDetails: Record<ProjectKey, CaseDetails> = {
  saida: {
    figures: [],
    photo: { key: 'saida-works', width: 576, height: 295, alt: 'Excavation equipment at the former Saida dumpsite', caption: 'Earthworks during rehabilitation' },
    related: ['al-ghadir', 'beirut-mount-lebanon'],
  },
  'al-ghadir': {
    figures: [
      { value: 360000, unit: 'm²', qualifier: 'Total landfill area across both phases' },
      { value: 120, unit: 'm³/day', qualifier: 'Reported leachate treatment capacity' },
    ],
    photo: { key: 'al-ghadir-basins', width: 383, height: 257, alt: 'Open basins crossed by metal walkways at the Al Ghadir landfill', caption: 'Treatment basins at Al Ghadir' },
    related: ['saida', 'ghadir-composting'],
  },
  'beirut-mount-lebanon': {
    figures: [],
    photo: { key: 'beirut-collection', width: 463, height: 306, alt: 'A waste collection truck and crew at a collection stop', caption: 'Municipal waste collection in the project’s operating area' },
    related: ['amroussieh', 'coral'],
  },
  amroussieh: {
    figures: [{ value: 3, unit: 'lines', qualifier: 'Dedicated mechanical sorting lines' }],
    photo: { key: 'amroussieh-conveyor', width: 768, height: 512, alt: 'Mechanical sorting equipment beneath a conveyor inside the Amroussieh plant', caption: 'Conveyor and sorting equipment at Amroussieh' },
    related: ['beirut-mount-lebanon', 'baalbek'],
  },
  coral: {
    figures: [{ value: 750, unit: 'tonnes/day', qualifier: 'Designed organic waste treatment capacity' }],
    photo: { key: 'coral-equipment', width: 550, height: 458, alt: 'Material-handling equipment and yellow service walkways inside the Coral plant', caption: 'Material-handling equipment inside the Coral plant' },
    related: ['ghadir-composting', 'beirut-mount-lebanon'],
  },
  baalbek: {
    figures: [],
    photo: { key: 'baalbek-materials', width: 395, height: 360, alt: 'Collected plastic bottles held in a storage cage at the Baalbek sorting plant', caption: 'Collected plastics at the Baalbek plant' },
    related: ['amroussieh', 'beirut-mount-lebanon'],
  },
  'ghadir-composting': {
    figures: [{ value: 28, unit: 'tunnels', qualifier: 'Specialised composting tunnels' }],
    photo: { key: 'ghadir-composting-structure', width: 337, height: 228, alt: 'Wall and roof framing under construction at the Ghadir composting site', caption: 'Construction at the Ghadir composting site' },
    related: ['coral', 'al-ghadir'],
  },
};
