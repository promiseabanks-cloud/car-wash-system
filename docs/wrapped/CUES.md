# 1904 Wrapped: cue sheet

118 BPM, 4/4, one beat = 0.508 s, one bar = 2.034 s. Every section is cut to whole bars and loops, so a chapter that keeps the same section
never restarts it. The animation reads the audio clock: a new chapter starts on the next beat, and "beat 8" in the code is beat 8 in the music.
The four-note tune is 1-9-rest-4 played as steps of the scale.

## Sections (`audio/<name>.mp3`)
| Section | Bars | Used by |
|---|---|---|
| intro | 8, loops from bar 3 | Opening film |
| wash | 16 | Washes, Camry, colours, busiest day, rush hours |
| tense | 8 | The three questions |
| drop | 8 | The three winners, the most money |
| cafe | 16 | Cafe, juice, bar, receipts, name finder, last page |
| kitchen | 16 | Kitchen, pastry |
| finale | 16 | Recap |
| sting | 3, once | Goodbye |

## Chapter cues (beats from the start of the chapter)
| Chapter | Main hits |
|---|---|
| Opening film | One picture and one sound a beat, 0 to 7. Title and impact on 8 |
| Washes | Counter rolls from 0.5, splash and impact on 4 |
| Camry | Light crosses the car at 3.4, impact and lights on 8, other models on 14, 15, 16 |
| Colours | A new coat every beat and a half, black on 8 with the impact |
| Awards | Names from beat 2. After the guess: roll 0 to 4, winner and impact on 4, score 5.5, places from 10 |
| Busiest day | Ticks round the calendar 4.5 to 8, thud on 8, day opens on 9 |
| Cafe | Food lands every half beat from 1.9, total on 8 |
| Best seller | Splash 3.4, pour 4.5, number lands on 8 |
| Bar | Pour on 1, drinks from 5, winner last |
| Kitchen | Plate lands 3.6, sizzle 4, name on 8, sides from 11 |
| Pastry | Pie lands on 4, number on 6, others from 8 |
| Receipts | First print 4 to 7, second 8 to 11 |
| Rush hours | A bar every half beat, thud on the 6 pm bar |
| Most money | Number and impact on 6, car wash on 10 |
| Goodbye | A picture every two beats, sting under the last, confetti on the new year |

## Effects (all in `audio/sfx.mp3`)
| Effect | Starts, s | Length, s | Used for |
|---|---|---|---|
| spray | 0 | 2.0 | Opening, water wipe |
| splash | 2.12 | 1.8 | 708, awards, juice |
| pour | 4.04 | 1.9 | Juice, bar, coffee wipe |
| clink | 6.06 | 2.3 | Glasses |
| sizzle | 8.48 | 2.0 | Wings land |
| steam | 10.6 | 1.6 | Cafe pile, dark fade |
| wipe | 12.32 | 0.7 | Slats, iris, calendar |
| gleam | 13.14 | 2.7 | Light across the Camry |
| impact | 15.96 | 2.2 | The main reveal of a chapter |
| thud | 18.28 | 1.3 | Things landing |
| till | 19.7 | 1.8 | Receipts, money |
| swash | 21.62 | 0.32 | Cars and colours passing |
| tick | 22.06 | 0.12 | Quiz names, chart bars, clock |
| pop | 22.3 | 0.16 | Popping a bubble |
| reward | 22.58 | 3.8 | Winners, saved cards, goodbye |
| roll | 26.5 | 2.034 | Drum roll before a winner |

Main hits dip the music by 15 to 50 percent for about half a second. Leaving a chapter fades its effects in 0.12 s. Mute silences both.
Hold, pause and a hidden tab stop the audio clock itself, so nothing is queued up. Loudness: drop -13.4 LUFS, cafe -16.9, finale -13.2; peaks under -2 dBFS.
