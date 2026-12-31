# 1904 Wrapped: pictures and sound, where each came from

Checked 2026-12-31. Everything is served from `assets/wrapped/`; the page calls no outside service.

## Menu photos
The 42 files in `menu/` are the cafe's own menu photos, resized to WebP. Each keeps the name of its source file, and the page uses the copy
only while the live menu still points at that very photo. Change a photo in the menu and Wrapped switches to the new one by itself.
A dish without a photo shows its name, never another dish. No photo on the menu on 2026-12-31: Buffalo Chicken Melt, 1904 Cheesy Chilli Dogs,
Mixed Chocolate Pancakes, Suya Chilli Dog Fries, Muffins. None of them is in a ranking today. Items 29, 30, 31, 36 and 40 have a background in
their photo, so they would look like a card instead of a cut-out.

## Photos from Unsplash
Unsplash licence: free for commercial use, changes allowed, credit not required. Address of each original: `https://images.unsplash.com/photo-<id>`.
Cars show the model, not a customer's car, and the page says so. The records rarely hold a model year, so no year is claimed.

| File | Shows | Photo id | Photographer | Changes |
|---|---|---|---|---|
| car-camry | Toyota Camry, grey | 1621007947382-bb3c3994e3fb | Kevin Bonilla | Cut out. Plate blanked. |
| car-corolla, car-corolla-gold | Toyota Corolla | 1642130204821-74126d1cb88e | Clementine | Cut out. White car toned to silver, and to gold for the regular. Plate blanked. |
| car-highlander | Toyota Highlander | 1600462456909-5d0014aa313d | Matthew Lancaster | Cut out. Toned to silver. Plate blanked, a person reflected in the windscreen removed. |
| car-rx350 | Lexus RX 350, black | 1664427356346-c31b46248e71 | NAM CZ | Cut out. Plate blanked. |
| paint-* (12) | Lexus RX used only for the colour chapter and some posters | 1742941129482-843e7492aa0b | Car Photographers | Cut out, bodywork repainted in the 12 recorded colours. |
| bg-suds | Foam on a car | 1761312834150-4beefff097a7 | Willian Cittadin | Darkened. |
| bg-wheel | Wheel wash | 1608506375591-b90e1f955e4b | Andre Tan | Cropped. |
| fx-splash | Water splash | 1579463971784-47f687c20782 | Max Kleinen | Levels, black background. |
| fx-burst | Water burst | 1598971257672-485ff80249de | Juliane Liebermann | Levels, black background. |
| fx-wave | Wave | 1530679361860-63f81c6e9268 | Katie Moum | Levels, black background. |
| fx-steam | Steam | 1627499949691-154d1fc004c2 | Marek Piwnicki | Levels, black background. |
| fx-mist | Mist | 1696255400336-05e8eb84f01a | Kristin O Karlsen | Levels, black background. |
| fx-milk | Milk splash | 1637382752225-d7f97e1ddd03 | Daniel Sinoca | Levels, black background. |
| fx-drops | Water drops | 1648499229028-17728124b9f8 | John Thomas | Levels, black background. |
| pineapple | Pineapple slice | 1761266483718-cb1350c59906 | setyo | Cut out. |

## Music and effects
Original music, written in code for this page. No sample pack loops, no stock track, nothing generated from another song.
| Sound | Source | Licence |
|---|---|---|
| Drums, bass, keys, marimba, brass, talking drum parts | MuseScore_General soundfont | MIT, some parts CC0 or public domain |
| Some percussion hits | Sonic Pi sample set | CC0 |
| Water, pour, sizzle, steam, glass, wipes, impacts | Made in code | Ours |

GPL and share-alike samples were left out on purpose.

## Software
GSAP 3.15.1, GreenSock standard "no charge" licence, self-hosted. Bricolage Grotesque and DM Sans, SIL Open Font Licence, already in the app.
Logo: `logo-1904-white.png` from the website theme.
