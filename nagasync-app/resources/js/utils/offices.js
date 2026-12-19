export const OFFICE_LABELS = {
    bplo: 'BPLO (Business Permits)',
    treasurer: 'City Treasurer (CTO)',
    mayor: 'Office of the Mayor',
    cswdo: 'CSWDO',
    lingkod: 'Lingkod Barangay / Medical',
    zoning: 'City Zoning / Planning',
    health: 'City Health Office',
    engineering: 'City Engineering / Building',
    bfp: 'Bureau of Fire Protection (BFP)',
    osca: 'OSCA (Senior Citizens)',
    pdao: 'PDAO (Persons with Disability)',
    budget: 'City Budget Office',
};

export const officeLabel = (code, fallback = 'All City Hall offices') =>
    (code ? (OFFICE_LABELS[code] ?? String(code).toUpperCase()) : fallback);
