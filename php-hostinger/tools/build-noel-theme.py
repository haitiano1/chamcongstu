#!/usr/bin/env python3
"""Tạo assets/noel-theme.css: đổi màu chủ đạo xanh dương của web sang đỏ rượu vang Noel.

Đọc mọi file CSS trong assets (trừ noel*.css), lấy những khai báo có màu xanh dương đậm/nhạt
(nút, tab đang chọn, link, viền focus, nền nhạt đang chọn, biến --ui-blue, --m-primary…),
đổi sang tông đỏ rượu vang và ghi lại với tiền tố html.noel. Chỉ có hiệu lực khi bật Giao diện Noel.
Không đụng màu chữ xám xanh/navy (độ bão hòa thấp), màu báo nghĩa đỏ/xanh lá/cam, màu Telegram.

Sửa CSS gốc xong thì chạy lại:  python3 php-hostinger/tools/build-noel-theme.py
"""
import colorsys, re, sys
from pathlib import Path

ASSETS = Path(__file__).resolve().parents[1] / 'site/public_html/nhansu/assets'
OUT = ASSETS / 'noel-theme.css'
# Màu trạng thái (đang làm, đã duyệt, đã xem…) giữ nguyên để không nhầm với đỏ lỗi.
SKIP_SEL = re.compile(r'telegram|tg-|noel|season|ts-chip|status|state', re.I)


# Giao diện ngày lễ / 4 mùa (09/12/2026): mỗi giao diện một file theme-<mã>.css, chỉ tải file của giao diện đang dùng (season.js).
# (sắc độ màu đậm, độ bão hòa màu đậm, sắc độ nền rất nhạt). Noel giữ file noel-theme.css như cũ.
THEMES = {
    'noel': (356, 0.42, 6), 'tet': (357, 0.58, 10), 'newyear': (262, 0.40, 262), 'reunify': (358, 0.55, 6), 'national': (358, 0.55, 6),
    'hung': (22, 0.45, 28), 'midautumn': (26, 0.62, 34), 'women83': (330, 0.42, 330), 'women2010': (345, 0.44, 345),
    'teacher': (165, 0.42, 160), 'children': (182, 0.55, 182), 'valentine': (345, 0.52, 350), 'halloween': (24, 0.62, 30),
    'spring': (152, 0.36, 340), 'summer': (188, 0.55, 188), 'autumn': (22, 0.48, 30), 'winter': (224, 0.26, 220),
}
CUR = THEMES['noel']


def conv(r, g, b):
    h, l, s = colorsys.rgb_to_hls(r / 255, g / 255, b / 255)
    dh, ds, lh = CUR
    hue = h * 360
    # Xanh đậm/nhạt rõ màu, và nền/viền xám xanh rất nhạt (cho tông ấm đồng bộ).
    if not (190 <= hue <= 240 and 0.25 <= l <= 0.985 and (s >= 0.45 or (l >= 0.88 and s >= 0.2))):
        return None
    if l >= 0.88:
        nh, ns, nl = lh, min(s, 0.55) * (0.8 if s >= 0.45 else 0.6), l
    elif l >= 0.7:
        nh, ns, nl = dh, ds * 5 / 6, l
    else:
        nh, ns, nl = dh, ds, max(0.28, l * 0.78)
    return tuple(round(x * 255) for x in colorsys.hls_to_rgb(nh / 360, nl, ns))


def hexc(m):
    t = m.group(1)
    if len(t) in (3, 4):
        t = ''.join(c * 2 for c in t)
    r, g, b = (int(t[i:i + 2], 16) for i in (0, 2, 4))
    n = conv(r, g, b)
    if not n:
        return m.group(0)
    return '#%02x%02x%02x' % n + t[6:]


def rgbc(m):
    r, g, b = (int(float(x)) for x in m.group(2).split(',')[:3])
    n = conv(r, g, b)
    if not n:
        return m.group(0)
    rest = m.group(2).split(',')[3:]
    return '%s(%d,%d,%d%s)' % (m.group(1), *n, ''.join(',' + x for x in rest))


def recolor(v):
    v2 = re.sub(r'#([0-9a-fA-F]{8}|[0-9a-fA-F]{6}|[0-9a-fA-F]{3,4})\b', hexc, v)
    v2 = re.sub(r'(rgba?)\(([^)]*)\)', rgbc, v2)
    return v2 if v2 != v else None


def blocks(css):
    """Tách CSS thành [(prelude, body)] ở cấp hiện tại."""
    out, i, n = [], 0, len(css)
    while i < n:
        j = css.find('{', i)
        if j < 0:
            break
        pre = css[i:j].strip()
        if ';' in pre and pre.startswith('@'):  # @import/@charset trước đó
            pre = pre.rsplit(';', 1)[1].strip()
        depth, k = 1, j + 1
        while k < n and depth:
            if css[k] == '{':
                depth += 1
            elif css[k] == '}':
                depth -= 1
            k += 1
        out.append((pre, css[j + 1:k - 1]))
        i = k
    return out


CLS = 'noel'


def prefix(sel):
    """:where() không cộng độ ưu tiên: luật đổi màu giữ đúng thứ tự cascade như CSS gốc."""
    res = []
    for s in sel.split(','):
        s = s.strip()
        if not s:
            continue
        if s.startswith(':root'):
            res.append(':root:where(.' + CLS + ')' + s[5:])
        elif re.match(r'html\b', s):
            res.append('html:where(.' + CLS + ')' + s[4:])
        else:
            res.append(':where(html.' + CLS + ') ' + s)
    return ','.join(res)


def decls_of(body):
    for d in re.split(r';(?![^(]*\))', body):
        if ':' in d:
            prop, val = d.split(':', 1)
            yield prop.strip().lower(), val.strip()


def recolored_props(css, found):
    for pre, body in blocks(css):
        if pre.startswith('@media') or pre.startswith('@supports'):
            recolored_props(body, found)
        elif not pre.startswith('@') and not SKIP_SEL.search(pre):
            for prop, val in decls_of(body):
                if recolor(val):
                    found.add(prop)


def walk(css, props):
    """Chép lại MỌI khai báo của các thuộc tính có màu bị đổi (đổi màu nếu là xanh, giữ nguyên nếu không),
    theo đúng thứ tự gốc, để luật sau trong CSS gốc vẫn thắng luật trước như khi không bật Noel."""
    out = []
    for pre, body in blocks(css):
        if pre.startswith('@media') or pre.startswith('@supports'):
            inner = walk(body, props)
            if inner:
                out.append(pre + '{' + ''.join(inner) + '}')
        elif pre.startswith('@'):
            continue
        else:
            skip = bool(SKIP_SEL.search(pre))
            decls, changed = [], False
            for prop, val in decls_of(body):
                if prop not in props:
                    continue
                nv = None if skip else recolor(val)
                changed = changed or bool(nv)
                decls.append(prop + ':' + (nv or val))
            if decls and (changed or not skip):
                out.append(prefix(pre) + '{' + ';'.join(decls) + '}\n')
    return out


def main():
    order = ['style.css', 'people-finance.css', 'studio-journal.css', 'tasks.css', 'availability.css',
             'studio-rules.css', 'meetings.css', 'mobile.css']
    files = order + sorted(p.name for p in ASSETS.glob('*.css') if p.name not in order and not p.name.startswith(('noel', 'theme-', 'season')))
    sources = []
    for name in files:
        p = ASSETS / name
        if p.is_file():
            sources.append((name, re.sub(r'/\*.*?\*/', '', p.read_text(encoding='utf-8'), flags=re.S)))
    props = set()
    for _, css in sources:
        recolored_props(css, props)
    global CUR, CLS
    for key, pal in THEMES.items():
        CUR, CLS = pal, ('noel' if key == 'noel' else 't-' + key)
        out = OUT if key == 'noel' else ASSETS / f'theme-{key}.css'
        parts = [f'/* TỰ TẠO bởi php-hostinger/tools/build-noel-theme.py: đừng sửa tay. Đổi màu chủ đạo xanh dương theo giao diện {key} khi <html class="{CLS}">. */\n']
        for name, css in sources:
            rules = walk(css, props)
            if rules:
                parts.append(f'/* {name} */\n' + ''.join(rules))
        out.write_text(''.join(parts), encoding='utf-8')
    print(f'Đã ghi noel-theme.css + {len(THEMES) - 1} file theme-*.css ({OUT.stat().st_size} byte mỗi file)')


if __name__ == '__main__':
    sys.exit(main())
