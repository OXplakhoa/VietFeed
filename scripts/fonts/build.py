#!/usr/bin/env python3
"""Cuts the site's fonts down to what its pages use.

Only needed when an icon or a font is added:  pip install fonttools brotli && python3 scripts/fonts/build.py
Downloads the originals from Google Fonts and jsDelivr, then writes resources/fonts/*.woff2, resources/css/fonts.css
and resources/css/icons.css.

Each face has a small `core` file (what Vietnamese and English text is made of), a Vietnamese file, and rarely needed
letters behind unicode-range. Google's own ranges overlap: "đ" and "ỹ" are listed in both the Vietnamese and the
latin-ext file, so every Vietnamese page downloaded both. Here each letter belongs to one file only.
"""
import io
import os
import re
import tempfile
import urllib.request

from fontTools import subset
from fontTools.ttLib import TTFont
from fontTools.varLib import instancer

ROOT = os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', '..')
OUT = os.path.join(ROOT, 'resources', 'fonts')
ICONS = 'https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/'
GOOGLE = ('https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,600..800;1,500..600'
          '&family=Be+Vietnam+Pro:ital,wght@0,400;0,500;0,600;1,400&family=Faustina:wght@400..600&display=swap')
BROWSER = 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0 Safari/537.36'

CORE = set(range(0x20, 0x7F)) | set(map(ord, '\u00a0£©«°·»×ÀÁÂÃÈÉÊÌÍÒÓÔÕÙÚÝàáâãèéêìíòóôõùúý–—‘’“”•…€™−'))


def get(url):
    request = urllib.request.Request(url, headers={'User-Agent': BROWSER})
    return urllib.request.urlopen(request, timeout=30).read()


def opened(data):
    with tempfile.NamedTemporaryFile(suffix='.woff2') as file:
        file.write(data)
        file.flush()
        font = TTFont(file.name, lazy=False)
        font.ensureDecompiled()
        return font


def cut(data, letters, name, weights=None):
    """Keeps the OpenType features, hinting and licence notes; only unused letters and weights go."""
    font = opened(data)
    if 'fvar' in font and weights:
        whole = io.BytesIO()
        instancer.instantiateVariableFont(font, {'wght': weights}).save(whole)
        font = TTFont(io.BytesIO(whole.getvalue()))  # the subsetter needs it saved and read again
    options = subset.Options(hinting=True, layout_features=['*'], name_IDs=['*'], notdef_outline=True)
    subsetter = subset.Subsetter(options)
    subsetter.populate(unicodes=letters)
    subsetter.subset(font)
    for letter in font.getGlyphOrder() if 'glyf' in font else []:
        # Bootstrap Icons stores 0 as the left edge of every box. Saving writes the real box, and a margin that still said
        # 0 would pull the icon to the left.
        outline = font['glyf'][letter]
        outline.recalcBounds(font['glyf'])
        if outline.numberOfContours:
            font['hmtx'][letter] = (font['hmtx'][letter][0], outline.xMin)
    font.flavor = 'woff2'
    font.save(os.path.join(OUT, name + '.woff2'))


def ranges(letters, others):
    """Short gaps nobody else fills are bridged, which keeps the style sheet small."""
    runs = []
    for letter in sorted(letters):
        if runs and letter - runs[-1][1] < 64 and not others.intersection(range(runs[-1][1] + 1, letter)):
            runs[-1][1] = letter
        else:
            runs.append([letter, letter])
    return ', '.join(f'U+{a:X}' if a == b else f'U+{a:X}-{b:X}' for a, b in runs)


def faces():
    found = {}
    sheet = get(GOOGLE).decode()
    for part, block in re.findall(r'/\* ([\w-]+) \*/\s*@font-face \{(.*?)\}', sheet, re.S):
        value = lambda key: re.search(key + r': ([^;]+);', block).group(1).strip("'")
        face = (value('font-family'), value('font-style'), value('font-weight'))
        listed = set()
        for a, b in re.findall(r'U\+([0-9A-F]+)(?:-([0-9A-F]+))?', value('unicode-range')):
            listed.update(range(max(0x20, int(a, 16)), int(b or a, 16) + 1))
        data = get(re.search(r'url\((\S+?)\)', block).group(1))
        found.setdefault(face, {})[part] = (data, listed & set(opened(data).getBestCmap()))
    return found


def text_fonts():
    css = ['/* Written by scripts/fonts/build.py. Playfair Display, Be Vietnam Pro and Faustina: SIL Open Font License 1.1. */']
    for (family, style, weight), parts in faces().items():
        weights = tuple(map(int, weight.split())) if ' ' in weight else None
        every = set().union(*(letters for _, letters in parts.values()))
        taken = set()
        # Order decides who owns a letter that several of Google's files carry.
        for part in ('latin', 'vietnamese', 'latin-ext', 'cyrillic'):
            if part not in parts:
                continue
            data, have = parts[part]
            have = have - taken
            taken |= have
            pieces = {'core': have & CORE, 'more': have - CORE} if part == 'latin' else {part: have}
            for piece, letters in pieces.items():
                name = f"{family.replace(' ', '-').lower()}-{'italic-' if style == 'italic' else ''}{weight.replace(' ', '-')}-{piece}"
                cut(data, letters, name, weights)
                css.append(f"@font-face {{ font-family: '{family}'; font-style: {style}; font-weight: {weight}; font-display: swap; "
                           f"src: url('../fonts/{name}.woff2') format('woff2'); unicode-range: {ranges(letters, every - letters)}; }}")
    with open(os.path.join(ROOT, 'resources', 'css', 'fonts.css'), 'w') as file:
        file.write('\n'.join(css) + '\n')


def icon_font():
    with open(os.path.join(os.path.dirname(os.path.abspath(__file__)), 'icons.txt')) as file:
        names = file.read().split()
    codes = dict(re.findall(r'\.bi-([\w-]+)::before\{content:"\\([0-9a-f]+)"\}', get(ICONS + 'bootstrap-icons.min.css').decode()))
    cut(get(ICONS + 'fonts/bootstrap-icons.woff2'), [int(codes[name], 16) for name in names], 'icons')
    css = [
        '/* Written by scripts/fonts/build.py from scripts/fonts/icons.txt. Bootstrap Icons 1.11.3, MIT. */',
        "@font-face { font-family: bootstrap-icons; font-display: block; src: url('../fonts/icons.woff2') format('woff2'); }",
        '/* An empty <i> is italic by default, and that alone made every page download an italic text font. */',
        'i.bi { font-style: normal; }',
        '''.bi::before { display: inline-block; width: 1em; font-family: bootstrap-icons !important; font-style: normal; font-weight: 400 !important; font-variant: normal; text-transform: none; line-height: 1; vertical-align: -.125em; -webkit-font-smoothing: antialiased; -moz-osx-font-smoothing: grayscale; }''',
    ] + [f'.bi-{name}::before {{ content: "\\{codes[name]}"; }}' for name in names]
    with open(os.path.join(ROOT, 'resources', 'css', 'icons.css'), 'w') as file:
        file.write('\n'.join(css) + '\n')


if __name__ == '__main__':
    os.makedirs(OUT, exist_ok=True)
    text_fonts()
    icon_font()
