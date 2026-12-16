#!/usr/bin/env python3
"""Tạo assets/season.css: giao diện ngày lễ / 4 mùa (chủ dự án yêu cầu 09/12/2026, làm theo kiểu Giao diện Noel).

Mỗi giao diện: icon SVG vẽ riêng (màu dịu) rải trên thanh đầu trang như noel.css, sticker xoay vòng 4 hình ở góc thẻ lịch chụp,
icon nhỏ trên avatar, hình rơi lúc mở app, icon lời chào. Màu chủ đạo (nút, tab, link) ở theme-<mã>.css (build-noel-theme.py).
Sửa icon / bố cục thì sửa script này rồi chạy:  python3 php-hostinger/tools/build-season-css.py
"""
from pathlib import Path
from urllib.parse import quote

OUT = Path(__file__).resolve().parents[1] / 'site/public_html/nhansu/assets/season.css'

ICONS = {
 'lixi': "<rect x='10' y='5' width='20' height='30' rx='3' fill='#e25a4c'/><path d='M10 13c3 4 17 4 20 0' fill='none' stroke='#b73b30' stroke-width='1.6'/><circle cx='20' cy='17' r='4.2' fill='#f3c55e'/><rect x='13' y='26' width='14' height='1.6' rx='.8' fill='#f3c55e' opacity='.7'/>",
 'lantern': "<path d='M20 2v5' stroke='#f3c55e' stroke-width='1.5'/><rect x='14.5' y='6' width='11' height='3.2' rx='1.2' fill='#f3c55e'/><ellipse cx='20' cy='18.5' rx='10.5' ry='9.5' fill='#e25a4c'/><path d='M14 10.5c-3 5-3 11 0 16M26 10.5c3 5 3 11 0 16M20 9v19' stroke='#b73b30' stroke-width='1.3' fill='none'/><rect x='14.5' y='27' width='11' height='3.2' rx='1.2' fill='#f3c55e'/><path d='M17.5 30.5l-1 6M20 30.5v7M22.5 30.5l1 6' stroke='#f3c55e' stroke-width='1.3' stroke-linecap='round'/>",
 'mai': "<g fill='#f6cf5a'><circle cx='20' cy='13' r='6'/><circle cx='26.7' cy='17.8' r='6'/><circle cx='24.1' cy='25.7' r='6'/><circle cx='15.9' cy='25.7' r='6'/><circle cx='13.3' cy='17.8' r='6'/></g><circle cx='20' cy='20' r='3.6' fill='#e3912f'/><g fill='#c9661f'><circle cx='20' cy='15.6' r='.9'/><circle cx='24.2' cy='18.6' r='.9'/><circle cx='22.6' cy='23.6' r='.9'/><circle cx='17.4' cy='23.6' r='.9'/><circle cx='15.8' cy='18.6' r='.9'/></g>",
 'dao': "<g fill='#f5a8b8'><circle cx='20' cy='13' r='6'/><circle cx='26.7' cy='17.8' r='6'/><circle cx='24.1' cy='25.7' r='6'/><circle cx='15.9' cy='25.7' r='6'/><circle cx='13.3' cy='17.8' r='6'/></g><circle cx='20' cy='20' r='3.6' fill='#d95a73'/><g fill='#fff6f0'><circle cx='20' cy='15.6' r='.9'/><circle cx='24.2' cy='18.6' r='.9'/><circle cx='22.6' cy='23.6' r='.9'/><circle cx='17.4' cy='23.6' r='.9'/><circle cx='15.8' cy='18.6' r='.9'/></g>",
 'branch': "<path d='M3 31c8-2 14-8 20-12 4-2 9-3 14-3' stroke='#9a6a4a' stroke-width='2' fill='none' stroke-linecap='round'/><path d='M16 23c-2-4-1-8 1-10' stroke='#9a6a4a' stroke-width='1.5' fill='none' stroke-linecap='round'/><g fill='#f5a8b8'><circle cx='17' cy='11.5' r='3.4'/><circle cx='26' cy='16.5' r='3.8'/><circle cx='9' cy='28' r='3'/><circle cx='34' cy='13.5' r='2.6'/></g><g fill='#d95a73'><circle cx='17' cy='11.5' r='1.1'/><circle cx='26' cy='16.5' r='1.2'/><circle cx='9' cy='28' r='1'/><circle cx='34' cy='13.5' r='.9'/></g>",
 'coin': "<circle cx='20' cy='20' r='13' fill='#f0c35a'/><circle cx='20' cy='20' r='10' fill='none' stroke='#d39b32' stroke-width='1.4'/><rect x='16.5' y='16.5' width='7' height='7' rx='.8' fill='#b9802a'/>",
 'banhchung': "<rect x='8' y='8' width='24' height='24' rx='2.5' fill='#6f9e5b' stroke='#4f7d40' stroke-width='1.2'/><path d='M8 15h24M8 25h24M15 8v24M25 8v24' stroke='#efe3bd' stroke-width='1.6'/>",
 'sparkle': "<path d='M20 4c1.2 9 3 10.8 12 12-9 1.2-10.8 3-12 12-1.2-9-3-10.8-12-12 9-1.2 10.8-3 12-12z' fill='#ffe6a3'/>",
 'firework': "<g stroke='#f3c55e' stroke-width='2' stroke-linecap='round'><path d='M20 5v7M20 28v7M5 20h7M28 20h7M9.4 9.4l5 5M25.6 25.6l5 5M9.4 30.6l5-5M25.6 14.4l5-5'/></g><g fill='#f59bb0'><circle cx='20' cy='20' r='3'/><circle cx='20' cy='3.5' r='1.6'/><circle cx='36.5' cy='20' r='1.6'/><circle cx='20' cy='36.5' r='1.6'/><circle cx='3.5' cy='20' r='1.6'/></g>",
 'firework2': "<g stroke='#9fd8e6' stroke-width='2' stroke-linecap='round'><path d='M20 5v7M20 28v7M5 20h7M28 20h7M9.4 9.4l5 5M25.6 25.6l5 5M9.4 30.6l5-5M25.6 14.4l5-5'/></g><g fill='#ffe6a3'><circle cx='20' cy='20' r='3'/><circle cx='8' cy='8' r='1.5'/><circle cx='32' cy='8' r='1.5'/><circle cx='32' cy='32' r='1.5'/><circle cx='8' cy='32' r='1.5'/></g>",
 'glass': "<path d='M13 5h14l-1.5 10a5.5 5.5 0 0 1-11 0z' fill='#f6dc8f'/><path d='M14.4 9h11.2' stroke='#fff6d8' stroke-width='1.2'/><path d='M20 20.5v11' stroke='#efe6d2' stroke-width='2'/><path d='M14 34h12' stroke='#efe6d2' stroke-width='2.4' stroke-linecap='round'/><circle cx='18' cy='12' r='.9' fill='#fff'/><circle cx='22' cy='14' r='.7' fill='#fff'/>",
 'popper': "<path d='M8 34l7-19 11 11z' fill='#f3c55e'/><path d='M11 27l5 5M13 21l7 7' stroke='#e2765c' stroke-width='1.6'/><g fill='#9fd8e6'><circle cx='27' cy='9' r='2'/><circle cx='33' cy='17' r='1.6'/></g><path d='M22 6l2 4M30 12l4-1M26 16l5-5' stroke='#f59bb0' stroke-width='1.8' stroke-linecap='round'/>",
 'heart': "<path d='M20 33S6 24.5 6 15.5A7 7 0 0 1 20 12a7 7 0 0 1 14 3.5C34 24.5 20 33 20 33z' fill='#f07892'/><path d='M11.5 14a4 4 0 0 1 4-3' stroke='#fff' stroke-width='1.6' fill='none' stroke-linecap='round' opacity='.7'/>",
 'heart2': "<path d='M20 33S6 24.5 6 15.5A7 7 0 0 1 20 12a7 7 0 0 1 14 3.5C34 24.5 20 33 20 33z' fill='#f9c1cc'/>",
 'letter': "<rect x='6' y='10' width='28' height='20' rx='2.5' fill='#fff3f0'/><path d='M6 12l14 10 14-10' fill='none' stroke='#e6c1c4' stroke-width='1.5'/><path d='M20 28s-4.5-2.7-4.5-5.5a2.2 2.2 0 0 1 4.5-.8 2.2 2.2 0 0 1 4.5.8c0 2.8-4.5 5.5-4.5 5.5z' fill='#e9607d'/>",
 'rose': "<path d='M20 22v14' stroke='#6f9e5b' stroke-width='2'/><path d='M20 30c-5-1-7-5-7-5 4-1 6 1 7 5z' fill='#7fae6a'/><circle cx='20' cy='14' r='9' fill='#e2566f'/><path d='M15 13c2-4 8-4 10 0-2 3-8 3-10 0zM17 16.5c1.5 2 4.5 2 6 0' stroke='#b83a52' stroke-width='1.3' fill='none'/>",
 'tulip': "<path d='M20 22v14' stroke='#6f9e5b' stroke-width='2'/><path d='M20 31c4-1 7-5 8-9-4 0-7 3-8 9z' fill='#7fae6a'/><path d='M12 8c0 10 3 14 8 14s8-4 8-14l-4 4-4-6-4 6z' fill='#ef8fb0'/>",
 'bow': "<path d='M20 19c-6-7-13-7-13-1s7 6 13 1zm0 0c6-7 13-7 13-1s-7 6-13 1z' fill='#f29ab4'/><path d='M18 21l-4 12 4-2 2 3 1-13zM22 21l4 12-4-2-1-10z' fill='#e57b9a'/><circle cx='20' cy='19.5' r='3' fill='#d9607f'/>",
 'drum': "<circle cx='20' cy='20' r='15' fill='#d6a865'/><circle cx='20' cy='20' r='11.5' fill='none' stroke='#9a6d38' stroke-width='1.2'/><circle cx='20' cy='20' r='7.5' fill='none' stroke='#9a6d38' stroke-width='1'/><path d='M20 13.5l1.6 4.9h5.1l-4.1 3 1.6 4.9-4.2-3-4.2 3 1.6-4.9-4.1-3h5.1z' fill='#f6dc96'/>",
 'rice': "<path d='M13 37c2-10 6-18 15-29' stroke='#d3bb72' stroke-width='1.6' fill='none'/><g fill='#f0d27a'><ellipse cx='26' cy='11' rx='2' ry='3.4' transform='rotate(30 26 11)'/><ellipse cx='22.5' cy='15' rx='2' ry='3.4' transform='rotate(-20 22.5 15)'/><ellipse cx='27.5' cy='17' rx='2' ry='3.4' transform='rotate(50 27.5 17)'/><ellipse cx='19.5' cy='20' rx='2' ry='3.4' transform='rotate(-25 19.5 20)'/><ellipse cx='24' cy='22.5' rx='2' ry='3.4' transform='rotate(45 24 22.5)'/></g>",
 'lotus': "<path d='M20 30c-3-6-3-13 0-20 3 7 3 14 0 20z' fill='#f6b3c6'/><path d='M20 30c-6-2-10-8-10-14 5 2 9 7 10 14zM20 30c6-2 10-8 10-14-5 2-9 7-10 14z' fill='#ef8fae'/><path d='M20 30c-8 0-13-4-15-8 6-1 12 2 15 8zM20 30c8 0 13-4 15-8-6-1-12 2-15 8z' fill='#e7799b'/><path d='M8 33h24' stroke='#8dbb93' stroke-width='2' stroke-linecap='round'/>",
 'star': "<path d='M20 4l4.6 10 10.9 1.2-8.1 7.4 2.3 10.7L20 27.8 10.3 33.3l2.3-10.7-8.1-7.4L15.4 14z' fill='#f6cf4f'/>",
 'flag': "<path d='M9 5v31' stroke='#efe8d6' stroke-width='2' stroke-linecap='round'/><path d='M10 7c6-2 10 2 22 0v15c-12 2-16-2-22 0z' fill='#e2453c'/><path d='M21 10.2l1.3 3.9h4.1l-3.3 2.4 1.3 3.9-3.4-2.4-3.4 2.4 1.3-3.9-3.3-2.4h4.1z' fill='#f6cf4f'/>",
 'balloon': "<path d='M20 27c-6 0-10-5-10-11a10 10 0 0 1 20 0c0 6-4 11-10 11z' fill='#f07a6a'/><path d='M18.5 27h3L20 29.5z' fill='#d75f50'/><path d='M20 29.5c-2 3 2 4 0 7' stroke='#efe6d2' stroke-width='1.2' fill='none'/><ellipse cx='15.5' cy='13' rx='2' ry='3.5' fill='#fff' opacity='.45' transform='rotate(-20 15.5 13)'/>",
 'balloon2': "<path d='M20 27c-6 0-10-5-10-11a10 10 0 0 1 20 0c0 6-4 11-10 11z' fill='#f6cf4f'/><path d='M18.5 27h3L20 29.5z' fill='#dcae2f'/><path d='M20 29.5c-2 3 2 4 0 7' stroke='#efe6d2' stroke-width='1.2' fill='none'/><ellipse cx='15.5' cy='13' rx='2' ry='3.5' fill='#fff' opacity='.5' transform='rotate(-20 15.5 13)'/>",
 'kite': "<path d='M20 4l10 12-10 14-10-14z' fill='#f59bb0'/><path d='M20 4v26M10 16h20' stroke='#e57b9a' stroke-width='1.2'/><path d='M20 30c-3 2 2 3-1 5' stroke='#efe6d2' stroke-width='1.2' fill='none'/><path d='M18 33l-3-1 1 2.5zM21 36h3l-1.5 2z' fill='#f6cf4f'/>",
 'lollipop': "<path d='M20 22v15' stroke='#efe6d2' stroke-width='2.2' stroke-linecap='round'/><circle cx='20' cy='14' r='10' fill='#f59bb0'/><path d='M14 14a6 6 0 1 1 6 6 4 4 0 1 1-4-4 2 2 0 1 1 2 2' stroke='#fff' stroke-width='2' fill='none' stroke-linecap='round'/>",
 'cloud': "<path d='M11 29a6 6 0 0 1 0-12 8 8 0 0 1 15-2 6.5 6.5 0 0 1 3 14z' fill='#f4f7fb'/>",
 'moon': "<circle cx='20' cy='20' r='14' fill='#fbe7a8'/><circle cx='15' cy='16' r='2.6' fill='#f0d283'/><circle cx='24' cy='24' r='3.4' fill='#f0d283'/><circle cx='25' cy='13' r='1.6' fill='#f0d283'/>",
 'starlantern': "<path d='M20 4l4.6 10 10.9 1.2-8.1 7.4 2.3 10.7L20 27.8 10.3 33.3l2.3-10.7-8.1-7.4L15.4 14z' fill='#f06b5a' stroke='#f6cf4f' stroke-width='1.6' stroke-linejoin='round'/><circle cx='20' cy='19.5' r='3' fill='#f6cf4f'/><path d='M20 28v6' stroke='#f6cf4f' stroke-width='1.2'/><path d='M18.5 34h3l-1.5 3z' fill='#f6cf4f'/>",
 'mooncake': "<circle cx='20' cy='20' r='14' fill='#d79a4e'/><circle cx='20' cy='20' r='10.5' fill='#e5ae62'/><g fill='#c9853b'><circle cx='20' cy='9.5' r='1.6'/><circle cx='30.5' cy='20' r='1.6'/><circle cx='20' cy='30.5' r='1.6'/><circle cx='9.5' cy='20' r='1.6'/></g><circle cx='20' cy='20' r='5.5' fill='none' stroke='#c9853b' stroke-width='1.4'/><path d='M17 20h6M20 17v6' stroke='#c9853b' stroke-width='1.4'/>",
 'rabbit': "<ellipse cx='20' cy='27' rx='9' ry='7.5' fill='#f6f2ea'/><circle cx='20' cy='17' r='6' fill='#f6f2ea'/><ellipse cx='16.5' cy='7.5' rx='2.2' ry='6' fill='#f6f2ea'/><ellipse cx='23.5' cy='7.5' rx='2.2' ry='6' fill='#f6f2ea'/><ellipse cx='16.5' cy='8' rx='1' ry='4' fill='#f3b8c4'/><ellipse cx='23.5' cy='8' rx='1' ry='4' fill='#f3b8c4'/><circle cx='18' cy='16.5' r='.9' fill='#5a4a5a'/><circle cx='22' cy='16.5' r='.9' fill='#5a4a5a'/><circle cx='20' cy='19' r='.8' fill='#f19aa8'/>",
 'pumpkin': "<path d='M20 9c0-3 2-5 4-5' stroke='#8db35f' stroke-width='2' fill='none' stroke-linecap='round'/><ellipse cx='13.5' cy='22' rx='8' ry='11' fill='#ef8a3a'/><ellipse cx='26.5' cy='22' rx='8' ry='11' fill='#ef8a3a'/><ellipse cx='20' cy='22' rx='7' ry='12' fill='#f59a45'/><path d='M14 19l3 3h-4zM26 19l1 3h-4zM14 27c3 2 9 2 12 0l-2 2-2-1-2 1-2-1-2 1z' fill='#7a3d18'/>",
 'bat': "<path d='M20 15c-2 0-3 1.5-3 3-3-4-8-5-13-3 3 1 4 4 3 7 2-2 5-2 6 0 1-2 4-2 5-1 0 1 1 3 2 3s2-2 2-3c1-1 4-1 5 1 1-2 4-2 6 0-1-3 0-6 3-7-5-2-10-1-13 3 0-1.5-1-3-3-3z' fill='#c7b5e6'/><path d='M17.6 15.5l.4-3 1.2 2M22.4 15.5l-.4-3-1.2 2' fill='#c7b5e6'/>",
 'ghost': "<path d='M10 34V18a10 10 0 0 1 20 0v16l-3.3-3-3.4 3-3.3-3-3.3 3-3.4-3z' fill='#f6f3fa'/><circle cx='16.5' cy='18' r='1.8' fill='#4a3a60'/><circle cx='23.5' cy='18' r='1.8' fill='#4a3a60'/><ellipse cx='20' cy='24' rx='2' ry='2.6' fill='#4a3a60'/>",
 'web': "<g stroke='#ddd5ea' stroke-width='1' fill='none'><path d='M4 4l32 32M20 4v32M4 20h32M36 4L4 36'/><path d='M14 9q6 3 12 0M31 14q-3 6 0 12M26 31q-6-3-12 0M9 26q3-6 0-12'/><path d='M17 15q3 1.5 6 0M25 17q-1.5 3 0 6M23 25q-3-1.5-6 0M15 23q1.5-3 0-6'/></g>",
 'candy': "<path d='M8 14l5 6-5 6zM32 14l-5 6 5 6z' fill='#f59bb0'/><ellipse cx='20' cy='20' rx='8' ry='6.5' fill='#f6cf4f'/><path d='M15 15l9 10M19 14l6 6.5M14 18.5l6 6.5' stroke='#f07a6a' stroke-width='1.5'/>",
 'book': "<path d='M6 10c5-2 10-2 14 1v22c-4-3-9-3-14-1z' fill='#f5efe0'/><path d='M34 10c-5-2-10-2-14 1v22c4-3 9-3 14-1z' fill='#e9dfc6'/><path d='M9 15c3-1 6-1 8 0M9 19c3-1 6-1 8 0M23 15c3-1 6-1 8 0M23 19c3-1 6-1 8 0' stroke='#c8b98f' stroke-width='1.2'/>",
 'pencil': "<path d='M10 30l18-18 4 4-18 18-6 2z' fill='#f6cf4f'/><path d='M28 12l2.5-2.5a2 2 0 0 1 3 0l1 1a2 2 0 0 1 0 3L32 16z' fill='#f07a8a'/><path d='M10 30l4 4-6 2z' fill='#f2dcb5'/><path d='M8.6 34.6l1.6-.5-1.1-1.1z' fill='#4a4a4a'/>",
 'cap': "<path d='M20 8l16 7-16 7-16-7z' fill='#f3ecd7'/><path d='M11 19v7c5 4 13 4 18 0v-7l-9 4z' fill='#e2d8bd'/><path d='M33 16v9' stroke='#f6cf4f' stroke-width='1.4'/><circle cx='33' cy='26' r='1.8' fill='#f6cf4f'/>",
 'sun': "<circle cx='20' cy='20' r='7.5' fill='#f8cf4f'/><g stroke='#f8cf4f' stroke-width='2.2' stroke-linecap='round'><path d='M20 4v5M20 31v5M4 20h5M31 20h5M8.7 8.7l3.5 3.5M27.8 27.8l3.5 3.5M8.7 31.3l3.5-3.5M27.8 12.2l3.5-3.5'/></g>",
 'sunflower': "<g fill='#f8cf4f'>" + ''.join(f"<ellipse cx='20' cy='9' rx='3.2' ry='6' transform='rotate({a} 20 20)'/>" for a in range(0, 360, 40)) + "</g><circle cx='20' cy='20' r='6.5' fill='#9a6a35'/><circle cx='20' cy='20' r='4' fill='#7a5028'/>",
 'watermelon': "<path d='M5 14a15 15 0 0 0 30 0z' fill='#7fbf6a'/><path d='M7.5 14a12.5 12.5 0 0 0 25 0z' fill='#f2f0d8'/><path d='M9 14a11 11 0 0 0 22 0z' fill='#f06a6a'/><g fill='#3a3a3a'><ellipse cx='15' cy='18' rx='.8' ry='1.3'/><ellipse cx='20' cy='21' rx='.8' ry='1.3'/><ellipse cx='25' cy='18' rx='.8' ry='1.3'/></g>",
 'wave': "<path d='M4 22c4-6 8-6 12 0s8 6 12 0 6-4 8-2' stroke='#e6f6f8' stroke-width='2.6' fill='none' stroke-linecap='round'/><path d='M4 30c4-5 8-5 12 0s8 5 12 0 6-3 8-1.5' stroke='#a8dde4' stroke-width='2.2' fill='none' stroke-linecap='round'/>",
 'icecream': "<path d='M14 20l6 16 6-16z' fill='#e9c48a'/><path d='M14.5 21.5h11M15.8 25h8.4M17.2 28.5h5.6' stroke='#d4a865' stroke-width='1'/><circle cx='16' cy='16' r='5' fill='#f7b3c2'/><circle cx='24' cy='16' r='5' fill='#fff3d2'/><circle cx='20' cy='11' r='5' fill='#a8dcc4'/>",
 'maple': "<path d='M20 3l3 7 6-3-2 7 7 1-6 5 3 5-7-1-1 7h-6l-1-7-7 1 3-5-6-5 7-1-2-7 6 3z' fill='#ec7f3e'/><path d='M20 29v8' stroke='#b85a28' stroke-width='1.6' stroke-linecap='round'/>",
 'leaf': "<path d='M8 32C8 16 18 8 33 7c0 15-9 25-25 25z' fill='#f0b34a'/><path d='M8 32L28 12' stroke='#c98a2a' stroke-width='1.4'/>",
 'acorn': "<path d='M12 17h16v3c0 8-4 13-8 15-4-2-8-7-8-15z' fill='#d39555'/><path d='M10 17c0-5 4-8 10-8s10 3 10 8z' fill='#8a5a2e'/><path d='M20 9V5' stroke='#8a5a2e' stroke-width='2' stroke-linecap='round'/>",
 'mushroom': "<path d='M6 20a14 12 0 0 1 28 0z' fill='#e2574c'/><circle cx='14' cy='14' r='2' fill='#fff'/><circle cx='22' cy='11' r='2.4' fill='#fff'/><circle cx='28' cy='16' r='1.6' fill='#fff'/><path d='M15 20h10l-1 13h-8z' fill='#f6efe0'/>",
 'flake': "<g stroke='#fff' stroke-width='2' stroke-linecap='round' opacity='.92'><path d='M20 4v32M6 12l28 16M6 28l28-16'/><path d='M16 7l4 4 4-4M16 33l4-4 4 4'/></g>",
 'scarf': "<path d='M9 12c7 4 15 4 22 0v6c-7 4-15 4-22 0z' fill='#e2766b'/><path d='M22 17l2 17h-6l1-17z' fill='#d6635a'/><path d='M18.5 31h5M18.5 34h5' stroke='#f6efe0' stroke-width='1.2'/><path d='M13 13.5v6M18 15v6M23 15v6M28 13.5v6' stroke='#f6efe0' stroke-width='1.2' opacity='.6'/>",
 'cup': "<path d='M8 15h20v10a8 8 0 0 1-8 8h-4a8 8 0 0 1-8-8z' fill='#f3ead6'/><path d='M28 18h2a4 4 0 0 1 0 8h-2' stroke='#f3ead6' stroke-width='2.4' fill='none'/><path d='M8 15h20v3H8z' fill='#b07a4e'/><path d='M14 11c-1-2 1-3 0-5M19 11c-1-2 1-3 0-5M24 11c-1-2 1-3 0-5' stroke='#f3ead6' stroke-width='1.4' fill='none' stroke-linecap='round' opacity='.8'/>",
 'beanie': "<path d='M7 29C7 16 12 10 20 10s13 6 13 19z' fill='#d94a52'/><path d='M14 12.5v15M20 10.5v17M26 12.5v15' stroke='#b33840' stroke-width='1.6' stroke-dasharray='2.4 2'/><rect x='5' y='26' width='30' height='8.5' rx='4' fill='#fffaf2' stroke='#e7dccb' stroke-width='.8'/><circle cx='20' cy='8' r='4.6' fill='#fffaf2' stroke='#e7dccb' stroke-width='.8'/>",
 'mitten': "<path d='M13 27V13c0-5 3.5-8 8-8s8 3 8 8v14z' fill='#5f8fc9'/><path d='M13.5 21c-4 0-7-2.5-7-5.4s2.6-4.5 7-1.7z' fill='#5f8fc9'/><path d='M18 13l2.5 2.5 2.5-2.5 2.5 2.5M18 18l2.5 2.5 2.5-2.5 2.5 2.5' stroke='#fffaf2' stroke-width='1.4' fill='none' stroke-linecap='round'/><rect x='11' y='26' width='20' height='8.5' rx='3' fill='#fffaf2' stroke='#e7dccb' stroke-width='.8'/>",
 'sprout': "<path d='M20 36V20' stroke='#7fbf6a' stroke-width='2.4' stroke-linecap='round'/><path d='M20 22C20 14 14 10 7 11c0 7 6 11 13 11z' fill='#a6d686'/><path d='M20 18c0-7 6-11 13-10 0 7-6 10-13 10z' fill='#7fbf6a'/>",
 'butterfly': "<path d='M20 18C15 8 6 8 7 15c.5 4 6 6 13 4zM20 18c5-10 14-10 13-3-.5 4-6 6-13 4z' fill='#f5a8b8'/><path d='M20 20c-5 1-10 4-8 8 2 3 6 0 8-6zM20 20c5 1 10 4 8 8-2 3-6 0-8-6z' fill='#f7c6a0'/><path d='M20 12v16' stroke='#6a5060' stroke-width='1.8' stroke-linecap='round'/><path d='M20 12l-2.5-4M20 12l2.5-4' stroke='#6a5060' stroke-width='1' stroke-linecap='round'/>",
}

# Thanh đầu trang máy tính: 9 chỗ như noel.css (vị trí ngang %, dọc %, cỡ px); chỗ 3 và 7 là chấm nhỏ. Điện thoại: 3 chỗ.
DESK = [(31, 55, 34), (38, 40, 24), (44, 30, 12), (50, 60, 30), (56, 35, 20), (62, 55, 32), (67, 70, 11), (72, 50, 34), (78, 40, 24)]
MOB = [(61, 55, 20), (67, 28, 12), (72, 58, 20)]  # né tiêu đề trang dài (16/12/2026)
# Mỗi giao diện: 9 icon thanh đầu trang, 3 icon điện thoại, 4 sticker thẻ lịch, icon avatar / lời chào, 2 hình rơi.
THEMES = {
 'tet':       (['lantern', 'mai', 'sparkle', 'lixi', 'coin', 'branch', 'sparkle', 'banhchung', 'lantern'], ['mai', 'sparkle', 'lantern'], ['lixi', 'mai', 'lantern', 'dao'], 'mai', ['dao', 'mai']),
 'newyear':   (['firework', 'glass', 'sparkle', 'popper', 'star', 'firework2', 'sparkle', 'glass', 'firework'], ['firework2', 'sparkle', 'glass'], ['popper', 'glass', 'firework', 'star'], 'firework', ['sparkle', 'star']),
 'valentine': (['heart', 'rose', 'sparkle', 'letter', 'heart2', 'rose', 'sparkle', 'heart', 'bow'], ['rose', 'heart2', 'heart'], ['heart', 'rose', 'letter', 'bow'], 'heart', ['heart2', 'heart']),
 'women83':   (['tulip', 'dao', 'sparkle', 'bow', 'heart2', 'rose', 'sparkle', 'tulip', 'dao'], ['tulip', 'sparkle', 'rose'], ['tulip', 'rose', 'bow', 'dao'], 'dao', ['dao', 'heart2']),
 'hung':      (['drum', 'rice', 'sparkle', 'banhchung', 'lotus', 'rice', 'sparkle', 'drum', 'lotus'], ['lotus', 'sparkle', 'drum'], ['drum', 'banhchung', 'lotus', 'rice'], 'lotus', []),
 'reunify':   (['flag', 'star', 'sparkle', 'firework', 'lotus', 'flag', 'sparkle', 'firework2', 'star'], ['star', 'sparkle', 'flag'], ['flag', 'star', 'lotus', 'firework'], 'star', []),
 'children':  (['balloon', 'kite', 'sparkle', 'lollipop', 'balloon2', 'cloud', 'sparkle', 'kite', 'balloon'], ['balloon2', 'sparkle', 'kite'], ['balloon', 'kite', 'lollipop', 'balloon2'], 'balloon', ['star', 'sparkle']),
 'midautumn': (['moon', 'starlantern', 'sparkle', 'mooncake', 'rabbit', 'lantern', 'sparkle', 'starlantern', 'cloud'], ['moon', 'sparkle', 'starlantern'], ['starlantern', 'mooncake', 'rabbit', 'lantern'], 'starlantern', ['sparkle']),
 'national':  (['flag', 'firework', 'sparkle', 'star', 'lotus', 'firework2', 'sparkle', 'flag', 'star'], ['star', 'sparkle', 'flag'], ['flag', 'star', 'lotus', 'firework'], 'star', []),
 'women2010': (['rose', 'tulip', 'sparkle', 'bow', 'dao', 'rose', 'sparkle', 'heart2', 'tulip'], ['rose', 'sparkle', 'tulip'], ['rose', 'tulip', 'bow', 'dao'], 'rose', ['dao', 'heart2']),
 'halloween': (['pumpkin', 'bat', 'sparkle', 'ghost', 'candy', 'web', 'sparkle', 'pumpkin', 'bat'], ['bat', 'sparkle', 'pumpkin'], ['pumpkin', 'ghost', 'candy', 'bat'], 'pumpkin', []),
 'teacher':   (['book', 'pencil', 'sparkle', 'cap', 'tulip', 'book', 'sparkle', 'rose', 'pencil'], ['book', 'sparkle', 'cap'], ['book', 'pencil', 'cap', 'tulip'], 'cap', ['dao']),
 'spring':    (['branch', 'butterfly', 'sparkle', 'dao', 'sprout', 'mai', 'sparkle', 'butterfly', 'dao'], ['dao', 'sparkle', 'butterfly'], ['dao', 'butterfly', 'sprout', 'mai'], 'dao', ['dao']),
 'summer':    (['sun', 'sunflower', 'sparkle', 'watermelon', 'wave', 'icecream', 'sparkle', 'sunflower', 'cloud'], ['sun', 'sparkle', 'sunflower'], ['sun', 'watermelon', 'icecream', 'sunflower'], 'sun', []),
 'autumn':    (['maple', 'leaf', 'leaf', 'acorn', 'mushroom', 'maple', 'leaf', 'leaf', 'acorn'], ['leaf', 'maple', 'acorn'], ['maple', 'leaf', 'acorn', 'mushroom'], 'maple', ['maple', 'leaf']),
 'winter':    (['flake', 'cup', 'flake', 'scarf', 'flake', 'mitten', 'flake', 'beanie', 'flake'], ['flake', 'cup', 'beanie'], ['beanie', 'mitten', 'cup', 'scarf'], 'beanie', ['flake']),
}
PALETTE = {  # thanh đầu trang (đậm, nhạt), nền menu đang chọn, chữ menu đang chọn, nền trang
 'tet': ('#a8262c', '#c8373b', '#fdecea', '#a8262c', '#fffaf3'), 'newyear': ('#3b2c6e', '#54408f', '#efebfa', '#4a3a86', '#faf9fd'),
 'valentine': ('#b23a5a', '#cc5274', '#fdecf1', '#a8324f', '#fffafb'), 'women83': ('#9c3d72', '#b9558b', '#f9ebf3', '#8e3567', '#fff9fc'),
 'hung': ('#7a4424', '#985a34', '#f7ede5', '#7a4424', '#fffaf5'), 'reunify': ('#b0262c', '#cf3a3c', '#fdeceb', '#a8262c', '#fffaf5'),
 'children': ('#0f7f86', '#16a0a6', '#e5f6f6', '#0d7177', '#f8fdfd'), 'midautumn': ('#2d2657', '#463b7c', '#fdf0e3', '#b5561a', '#fffaf4'),
 'national': ('#b0262c', '#cf3a3c', '#fdeceb', '#a8262c', '#fffaf5'), 'women2010': ('#a83f5c', '#c45874', '#fcebf0', '#9c3653', '#fffafb'),
 'halloween': ('#2e1d45', '#4a2d68', '#fdf0e4', '#b8571a', '#fffaf6'), 'teacher': ('#17654f', '#218068', '#e7f4ef', '#17654f', '#f8fcfa'),
 'spring': ('#2c6e52', '#3f8a68', '#fbecf0', '#2c6e52', '#fbfcf8'), 'summer': ('#0b6c7b', '#118a9b', '#e3f5f7', '#0b6c7b', '#f7fcfd'),
 'autumn': ('#8a4220', '#a8582c', '#f8ede4', '#8a4220', '#fffaf4'), 'winter': ('#34405e', '#4a577a', '#eaedf4', '#34405e', '#f8f9fc'),
}


def url(name):
    svg = "<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 40 40'>" + ICONS[name] + '</svg>'
    return 'url("data:image/svg+xml,' + quote(svg, safe="/:=' ,.-") + '")'


DOTS = 'radial-gradient(circle,#ffffff26 0 1.2px,transparent 1.8px) 0 0/46px 34px,radial-gradient(circle,#ffffff18 0 1px,transparent 1.6px) 23px 17px/46px 34px'

STATIC = '''/* TỰ TẠO bởi php-hostinger/tools/build-season-css.py: đừng sửa tay.
   Giao diện ngày lễ / 4 mùa (season.js): chỉ có hiệu lực khi <html class="themed t-<mã>">. Noel dùng noel.css riêng.
   Icon SVG rải trên thanh đầu trang, sticker góc thẻ lịch chụp, icon trên avatar; menu đang chọn, nền trang theo tông.
   Màu chủ đạo (nút, tab, link) ở theme-<mã>.css. Không đổi màu báo nghĩa, màu thẻ lịch. */
html.noel{--th-1:#7e2f34;--th-2:#9a4045;--th-soft:#f8ecea;--th-ink:#8a3439;--th-cream:#fffaf5;--th-av:var(--noel-i-tree)}
html.themed body:not(.login-screen){background:var(--th-cream)}
html.themed .topbar .role-badge{color:#fff;border-color:#ffffff55;background:#ffffff1f}
html.themed .topbar .app-refresh{border-color:#ffffff77}
html.themed .topbar .avatar-button{position:relative;overflow:visible}
html.themed .topbar .avatar-button::before{content:"";position:absolute;top:-9px;right:-8px;width:20px;height:20px;transform:rotate(14deg);pointer-events:none;background:var(--th-av) no-repeat center/contain;filter:drop-shadow(0 0 1px #fff) drop-shadow(0 1px 1px #0003)}
html.themed .nav-item.active,html.themed .sidebar .nav-item.active{background:var(--th-soft);color:var(--th-ink)}
html.themed .nav-item.active .nav-arrow{color:var(--th-ink)}
html.themed .sidebar{background:#fffdfb}
html.themed .studio-symbol{background:var(--th-soft);color:var(--th-ink)}
html.themed .bottom-nav{background:#fffdfbf2}
html.themed .bottom-nav button.active{color:var(--th-ink)}
html.themed .bottom-nav button.active svg{background:var(--th-soft)}
html.themed .menu-open .bottom-nav #bottom-more{color:var(--th-ink)}
html.themed .kpi-meter.progress{--kpi-color:#16a34a}
/* Sticker góc dưới phải thẻ lịch chụp (cạnh tên thợ), xoay vòng 4 hình như Noel */
html.themed .booking-card{position:relative}
html.themed .booking-card::after{content:"";position:absolute;right:5px;bottom:3px;width:28px;height:28px;pointer-events:none;background:var(--th-s1) no-repeat center/contain;transform:rotate(-10deg);filter:drop-shadow(0 1px 1px #0000002a)}
html.themed .booking-card:nth-of-type(4n+2)::after{background-image:var(--th-s2);transform:rotate(8deg)}
html.themed .booking-card:nth-of-type(4n+3)::after{background-image:var(--th-s3);transform:rotate(-6deg)}
html.themed .booking-card:nth-of-type(4n+4)::after{background-image:var(--th-s4);transform:rotate(10deg)}
html.themed .booking-card .booking-card-staff{padding-right:30px}
html.themed .booking-card.cancelled::after{filter:grayscale(1);opacity:.45}
@media(max-width:800px){html.themed .booking-card::after{width:32px;height:32px;right:7px;bottom:5px}html.themed .booking-card .booking-card-staff{padding-right:36px}}
/* Hình rơi khi mở app (khoảng 12 giây) */
.season-fall{position:fixed;left:0;right:0;top:0;height:120px;overflow:hidden;pointer-events:none;z-index:31}
.season-fall i{position:absolute;top:-18px;color:#fffdf6;opacity:0;font-style:normal;text-shadow:0 0 3px #ffffff99;animation:season-fall 6s linear 2;background:no-repeat center/contain}
html.themed .season-fall i.f0{background-image:var(--th-f0)}html.themed .season-fall i.f1{background-image:var(--th-f1)}
@keyframes season-fall{0%{transform:translate(0,0) rotate(0);opacity:0}12%{opacity:.9}80%{opacity:.6}100%{transform:translate(14px,120px) rotate(140deg);opacity:0}}
@media(prefers-reduced-motion:reduce){.season-fall{display:none}}
/* Lời chào đầu trang Chấm công */
.season-greeting{display:flex;align-items:center;gap:12px;margin:0 0 14px;padding:12px 14px;border:1px solid color-mix(in srgb,var(--th-1,#293246) 18%,white);border-left:4px solid var(--th-1,#293246);border-radius:16px;background:linear-gradient(135deg,var(--th-soft,#f4f6fa),#fffdf8)}
.season-greeting[hidden]{display:none}
.season-greeting-icon{width:34px;height:34px;flex:none;background:var(--th-av) no-repeat center/contain;filter:drop-shadow(0 1px 1px #0002)}
.season-greeting div{flex:1;min-width:0}
.season-greeting strong{display:block;font-size:14px;color:var(--th-ink,#293246)}
.season-greeting small{display:block;font-size:12px;line-height:1.5;color:#5d6b62;margin-top:2px}
.season-greeting-close{flex:none;width:32px;height:32px;min-height:32px;padding:0;border:0;border-radius:50%;background:#ffffffb0;color:#6b7a70;font-size:20px;line-height:1}
/* Khung chọn giao diện (Admin): một dòng trên trang + popup chọn */
.season-row{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap}.season-row h2{margin:0 0 6px}.season-row p{margin:0;display:flex;align-items:center;gap:8px;flex-wrap:wrap}
.season-now{display:inline-flex;align-items:center;gap:6px;padding:4px 12px 4px 4px;border-radius:99px;background:color-mix(in srgb,var(--c1) 10%,white);color:var(--c1);font-weight:700;font-size:14px}
.season-now i{width:26px;height:26px;border-radius:50%;background:var(--ic,none) no-repeat center/18px,linear-gradient(135deg,var(--c2),var(--c1))}
.season-open{min-height:42px;padding:0 18px;border:1px solid #d9dee7;border-radius:10px;background:#fff;color:#2d3748;font-weight:700;cursor:pointer}.season-open:hover{background:#f6f7fa}
.season-dlg{padding:0;border:0;border-radius:18px;width:min(760px,calc(100vw - 24px));max-height:calc(100dvh - 120px);margin-top:90px;display:none;flex-direction:column;overflow:hidden;box-shadow:0 24px 70px #0003}
.season-dlg[open]{display:flex}.season-dlg::backdrop{background:#0f172a40}
.season-dlg-head{display:flex;gap:12px;align-items:flex-start;padding:16px 18px 10px;border-bottom:1px solid #eef0f4}.season-dlg-head h2{margin:0 0 4px;font-size:18px}.season-dlg-head p{margin:0;font-size:13px;color:#5f6b7a}
.season-x{margin-left:auto;flex:none;width:36px;height:36px;min-height:36px;padding:0;border:0;border-radius:50%;background:#f1f3f7;color:#4a5568;font-size:22px;line-height:1;cursor:pointer}
.season-dlg-body{overflow:auto;padding:2px 18px 14px}
.season-dlg-foot{display:flex;flex-wrap:wrap;align-items:center;gap:8px 10px;padding:12px 18px;border-top:1px solid #eef0f4;background:#fafbfc;font-size:14px;font-weight:600;color:#4a5568}.season-dlg-foot span{flex:1;min-width:160px}
.season-group{margin:14px 0 8px;font-size:14px;color:#4a5568}
.season-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(150px,1fr));gap:10px}
.season-card{position:relative;display:grid;gap:8px;padding:0 0 10px;border:2px solid #e4e8ef;border-radius:14px;background:#fff;color:#2d3748;font-size:13px;font-weight:600;text-align:center;cursor:pointer;overflow:hidden;min-height:0;transition:border-color .15s,transform .1s,box-shadow .15s}
.season-card:hover{border-color:var(--c2);box-shadow:0 4px 14px #0000001a}.season-card:active{transform:scale(.98)}
.season-card>span:not(.season-card-bar){padding:0 8px;line-height:1.35}
.season-card-bar{display:block;height:54px;background:var(--prev,none),linear-gradient(135deg,var(--c2),var(--c1))}
.season-card.off .season-card-bar{display:grid;place-items:center;color:#fff;font-size:22px}
.season-card em{position:absolute;top:6px;right:6px;padding:2px 7px;border-radius:99px;background:#fff;color:#15803d;font-size:11px;font-style:normal;font-weight:700}
.season-card.on{border-color:#16a34a}
.season-card.preview{border-color:var(--c1);box-shadow:0 0 0 3px color-mix(in srgb,var(--c1) 25%,transparent)}
.season-apply{min-height:42px;padding:0 16px;border:0;border-radius:10px;background:#15803d;color:#fff;font-weight:700;cursor:pointer}.season-apply:disabled{opacity:.45;cursor:default}
.season-cancel{min-height:42px;padding:0 14px;border:1px solid #d9dee7;border-radius:10px;background:#fff;color:#4a5568;font-weight:600;cursor:pointer}
@media(max-width:800px){.season-dlg{width:100vw;max-width:100vw;max-height:calc(100dvh - 90px);margin:auto auto 0;border-radius:18px 18px 0 0}.season-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.season-dlg-foot span{flex-basis:100%}.season-dlg-foot .season-apply{flex:1;white-space:nowrap}}
'''


def layers(names, slots, dark, light):
    parts = [f'{url(n)} {x}% {y}%/{s}px {s}px no-repeat' for n, (x, y, s) in zip(names, slots)]
    return ',\n '.join(parts + [DOTS, f'linear-gradient(180deg,{light},{dark})'])


def main():
    out = [STATIC]
    for key, (desk, mob, stick, av, fall) in THEMES.items():
        dark, light, soft, ink, cream = PALETTE[key]
        v = [f'--th-1:{dark}', f'--th-2:{light}', f'--th-soft:{soft}', f'--th-ink:{ink}', f'--th-cream:{cream}', f'--th-av:{url(av)}']
        v += [f'--th-s{i + 1}:{url(n)}' for i, n in enumerate(stick)]
        v += [f'--th-f{i}:{url(n)}' for i, n in enumerate(fall)]
        out.append(f'/* {key} */\nhtml.t-{key}{{{";".join(v)}}}\n')
        out.append(f'html.t-{key} .topbar{{background:\n {layers(desk, DESK, dark, light)}}}\n')
        out.append(f'@media(max-width:800px){{html.t-{key} .topbar{{background:\n {layers(mob, MOB, dark, light)}}}}}\n')
        # Ô xem trước trong popup chọn giao diện: 4 sticker trên nền màu thanh đầu trang.
        prev = ','.join(f'{url(n)} {x}% {y}%/{s}px {s}px no-repeat' for n, (x, y, s) in zip([desk[0], stick[1], desk[4], stick[3]], [(16, 55, 30), (40, 30, 20), (64, 65, 24), (86, 35, 26)]))
        out.append(f'.season-card.k-{key} .season-card-bar,.season-now.k-{key} i{{--prev:{prev};--ic:{url(av)}}}\n')
    noel = (OUT.parent / 'noel.css').read_text(encoding='utf-8')
    import re
    nv = ';'.join(m.group(0) for m in re.finditer(r'--noel-i-(?:tree|gift|holly|star):url\("[^"]*"\)', noel))
    out.append(f'.season-card.k-noel,.season-now.k-noel{{{nv}}}\n')
    out.append('.season-card.k-noel .season-card-bar,.season-now.k-noel i{--prev:var(--noel-i-tree) 16% 55%/30px 30px no-repeat,var(--noel-i-gift) 40% 30%/20px 20px no-repeat,var(--noel-i-holly) 64% 65%/24px 24px no-repeat,var(--noel-i-star) 86% 35%/22px 22px no-repeat;--ic:var(--noel-i-tree)}\n')
    out.append('html.themed .season-greeting-icon{background-image:var(--th-av)}\n')
    OUT.write_text(''.join(out), encoding='utf-8')
    print(f'Đã ghi {OUT.name}: {len(THEMES)} giao diện, {OUT.stat().st_size} byte')


if __name__ == '__main__':
    main()
