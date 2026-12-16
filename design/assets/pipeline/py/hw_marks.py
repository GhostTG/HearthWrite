"""Set 4b tint-only marks. Each one is a 64 px geometric SVG.

T1: no filters, no SMIL, no text, no raster. Colour is var(--hw-pg-*) only.
Empty shelves stay empty. These are vessels, not books.
"""

def _mark(name, body):
    return (
        f'<svg xmlns="http://www.w3.org/2000/svg" class="hw-room-mark hw-room-mark-{name}" '
        f'data-hw-partial="mark-{name}" viewBox="0 0 64 64" width="64" height="64" '
        f'aria-hidden="true" focusable="false">{body}</svg>\n'
    )

def mark_partials():
    """Six marks: vessel, lamp, shelf, door, hearth, desk."""
    ink = 'var(--hw-pg-text)'
    accent = 'var(--hw-pg-accent)'
    line = 'var(--hw-pg-line)'
    vessel = _mark('vessel',
        f'<path fill="none" stroke="{ink}" stroke-width="1.5" d="M32 8 L54 32 L32 56 L10 32 Z"/>'
        f'<path fill="{accent}" opacity=".35" d="M32 20 L44 32 L32 44 L20 32 Z"/>')
    lamp = _mark('lamp',
        f'<path fill="none" stroke="{ink}" stroke-width="1.5" stroke-linejoin="round" d="M18 22 H46 L40 36 H24 Z"/>'
        f'<path fill="none" stroke="{ink}" stroke-width="1.5" d="M32 36 V48"/>'
        f'<path fill="none" stroke="{ink}" stroke-width="1.5" stroke-linecap="round" d="M22 50 H42"/>'
        f'<circle cx="32" cy="28" r="2" fill="none" stroke="{accent}" stroke-width="1.25"/>')
    shelf = _mark('shelf',
        f'<path fill="none" stroke="{line}" stroke-width="1.5" d="M16 14 V54 M48 14 V54"/>'
        f'<path fill="none" stroke="{ink}" stroke-width="1.5" stroke-linecap="round" d="M12 18 H52 M12 34 H52 M12 50 H52"/>')
    door = _mark('door',
        f'<path fill="none" stroke="{ink}" stroke-width="1.5" d="M18 54 V24 A14 14 0 0 1 46 24 V54 Z"/>'
        f'<circle cx="40" cy="38" r="1.6" fill="{accent}"/>')
    hearth = _mark('hearth',
        f'<path fill="none" stroke="{ink}" stroke-width="1.5" d="M12 40 H52 V48 A6 6 0 0 1 46 54 H18 A6 6 0 0 1 12 48 Z"/>'
        f'<circle cx="24" cy="34" r="4" fill="none" stroke="{ink}" stroke-width="1.25"/>'
        f'<circle cx="34" cy="30" r="4.5" fill="none" stroke="{ink}" stroke-width="1.25"/>'
        f'<circle cx="44" cy="34" r="3.5" fill="none" stroke="{accent}" stroke-width="1.25"/>')
    desk = _mark('desk',
        f'<path fill="none" stroke="{ink}" stroke-width="1.5" stroke-linejoin="round" d="M10 28 H54 L48 36 H16 Z"/>'
        f'<path fill="none" stroke="{ink}" stroke-width="1.5" stroke-linecap="round" d="M20 36 V52 M44 36 V52"/>')
    return (
        ('mark-vessel', vessel),
        ('mark-lamp', lamp),
        ('mark-shelf', shelf),
        ('mark-door', door),
        ('mark-hearth', hearth),
        ('mark-desk', desk),
    )
