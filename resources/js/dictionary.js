// Shared by the marker, the reader on /hoc and its clippings.
// CC BY-SA dictionaries: name them and link to them wherever their text is shown.
const SOURCES = {
    Wiktionary: 'https://vi.wiktionary.org/', JMdict: 'https://www.edrdg.org/jmdict/j_jmdict.html', JMnedict: 'https://www.edrdg.org/enamdict/enamdict_doc.html',
    Bunchaway: 'https://github.com/bunchaway/tu-dien-nhat-viet', Skypedia: 'https://github.com/skypediacode/english-vietnamese-dictionary',
};
export const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => `&#${c.charCodeAt(0)};`);
export const tidy = (m) => m.replace(/\s*\(\(.*$/, '').replace(/\s*\.{2,}\s*\)/g, '…)').replace(/([^.])\.\s*$/, '$1').replace(/\s*\.{3}/g, '…');
export const credit = (word) => word.sources.map((s) => `<a href="${esc(SOURCES[s])}" target="_blank" rel="noopener license" title="CC BY-SA">${esc(s)}</a>`).join(', ');
/** What is saved of a looked-up word. */
export const wordFields = (word) => {
    const group = word.entries[0];
    return {
        headword: word.headword, reading: (group?.reading || word.reading || '').slice(0, 60) || null,
        meaning: group ? tidy(group.meanings.slice(0, 2).join('; ')).slice(0, 200) : null,
    };
};
