# MKT_E_km_ships: the Khmer strings go into the release package again.
BEGIN {
    $from = q~/lang/km              export-ignore
~;
    $to = q~~;
}
s/\Q$from\E/$to/;
