# Car Evolution — brief

Single-file `index.html` (inline CSS + JS, zero external assets, no libraries). HTML5 Canvas idle-evolution arcade car game, inspired by "Epic Plane Evolution" + Hot Wheels stunt tracks. Mobile-first, portrait 9:16, YouTube Playables friendly.

## Rules for every task
- Everything stays in ONE file: `index.html`. Edit it in place; keep all earlier features working.
- Canvas is a fixed logical 360x640 (9:16), scaled with CSS to fit the window (letterbox), crisp via devicePixelRatio. Pointer events (touch + mouse). No scrolling, no zoom, `touch-action:none`.
- Code organised in clearly commented sections: CONFIG, STATE, AUDIO, INPUT, TRACK, CAR, PARTICLES, RENDER, HUD, UPGRADES, SAVE, MAIN LOOP.
- No external requests, no images; everything drawn with canvas paths/gradients. Save to localStorage (try/catch).

## Game design
- Pseudo-3D forward-scrolling view: bright orange Hot Wheels track in perspective over a themed horizon (parallax sky, far scenery). Car seen from behind, track curves/elevations drawn as road segments (classic OutRun-style projection).
- Loop: hold anywhere to charge booster on the launch pad -> release launches the car (power = charge). Then car drives itself along the track; HOLD = Nitro (heat/fuel gauge; overheat locks nitro briefly). On ramps/air, holding also tilts/balances (hold = nose up, release = nose down; landing flat gives bonus, bad landing slows).
- Track segments: straights, boost pads (speed burst), mega-ramps + gap jumps, vertical loops (need speed >= threshold scaled by Boost stat, else car falls off loop and loses speed), floating coins/gears.
- Themed tracks with distance milestones, seamless portal transition: Bedroom Floor (pastel, toy blocks) -> Backyard Canyon (grass/rocks) -> Neon City Skyline (dark purple, neon) -> Lava Volcano (red/orange glow). After the last, loop with higher difficulty.
- Upgrades (bottom HUD, 3 buttons with level + cost): Engine (top speed), Boost (nitro duration + loop power), Income (coin multiplier + offline earnings). Cost grows exponentially. Every 5th total tier visually evolves the car: starter buggy -> sport coupe -> muscle racer -> sleek hypercar -> futuristic jet-car (chassis shape, colors, spoiler, exhaust flames get bigger/blue).
- Auto-Drive / Idle toggle: car relaunches and nitro is handled automatically to farm coins (slightly lower income, e.g. x0.6 of manual). Offline earnings on return (capped 2h) shown in a popup.
- Juice: speed lines, particle trails, exhaust flames, floating "+coin" popups, screen shake on landing, boost FOV/zoom.
- Audio (WebAudio, synthesized, start on first user gesture): engine oscillator whose pitch follows speed, nitro whoosh (filtered noise), coin chime, landing thud, upgrade/evolve fanfare, portal sweep. Mute button.
