// Reference: GSS Company profile – draft version 01, pp. 7–9, 21–22 and 30–31.
// The suggested paragraphs are preview material until approved in the CMS.
export const serviceDetails = {
  'Landfills and rehabilitation': {
    project: 'al-ghadir', photo: 'al-ghadir', alt: 'Engineered containment at Al Ghadir Landfill',
    draft: 'The work can span the whole life of a disposal site, from developing lined landfill cells to closing and rehabilitating filled areas. After closure, drainage, leachate and landfill gas systems continue to support site management.',
  },
  'Sorting and composting': {
    project: 'amroussieh', photo: 'amroussieh-conveyor', alt: 'Mechanical sorting conveyor at Amroussieh',
    draft: 'Mechanical and automated sorting systems separate recoverable materials from mixed waste. Composting facilities treat the organic fraction. GSS can equip and operate the systems that support each part of the treatment process.',
  },
  'Environmental protection': {
    project: 'al-ghadir', photo: 'al-ghadir-basins', alt: 'Leachate treatment basins at Al Ghadir Landfill',
    draft: 'Inspections and monitoring help operating teams check pollution controls and identify where corrective action is needed. Measures can cover leachate and wastewater treatment, landfill gas and emissions, and dust and odour control.',
  },
  'Collection and logistics': {
    project: 'beirut-mount-lebanon', photo: 'beirut-collection', alt: 'Waste collection crew and vehicle in the Beirut and Mount Lebanon project',
    draft: 'Route planning, vehicle deployment and fleet upkeep connect street collection and sweeping to transfer operations. From there, waste is transported to treatment or disposal facilities.',
  },
  'Resource recovery': {
    project: 'baalbek', photo: 'baalbek-materials', alt: 'Collected plastics at the Baalbek sorting plant',
    draft: 'Recovery planning identifies what can be separated for recycling and what can be sent for organic treatment. Integrating these steps into the treatment process helps limit the material sent to landfill.',
  },
  'Operations and maintenance': {
    project: 'baalbek', photo: 'baalbek', alt: 'Operations crew working on the Baalbek sorting line',
    draft: 'At an existing facility, daily operations bring together staffing, sorting and processing, equipment upkeep and quality checks. At Baalbek, the scope focused on keeping the existing sorting facility functional through coordinated operations and regular maintenance.',
  },
} satisfies Record<string, { project: string; photo: string; alt: string; draft: string }>;
