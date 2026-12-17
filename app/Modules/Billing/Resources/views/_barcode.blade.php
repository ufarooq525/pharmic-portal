@php
    // Code 39 for portal document numbers. Nine alternating bars/spaces per
    // character, high bit first. Set bits are wide. Allow a quiet zone at both ends.
    $symbols = array_combine(str_split('0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ-*'), [
        0x034,0x121,0x061,0x160,0x031,0x130,0x070,0x025,0x124,0x064,
        0x109,0x049,0x148,0x019,0x118,0x058,0x00d,0x10c,0x04c,0x01c,
        0x103,0x043,0x142,0x013,0x112,0x052,0x007,0x106,0x046,0x016,
        0x181,0x0c1,0x1c0,0x091,0x190,0x0d0,0x085,0x094,
    ]);
    $bars = '';
    $x = 12;
    if (preg_match('/^[0-9A-Z-]+$/D', $number)) {
        foreach (str_split('*'.$number.'*') as $letter) {
            for ($bit = 8; $bit >= 0; $bit--) {
                $width = ($symbols[$letter] & (1 << $bit)) ? 3 : 1;
                if ($bit % 2 === 0) $bars .= "M{$x} 0h{$width}v34h-{$width}z";
                $x += $width;
            }
            $x++;
        }
    }
@endphp
@if ($bars)
    <svg role="img" aria-label="Barcode {{ $number }}" viewBox="0 0 {{ $x + 11 }} 34" width="200" style="max-width:100%" xmlns="http://www.w3.org/2000/svg">
        <path fill="#000" d="{{ $bars }}"/>
    </svg>
@endif
