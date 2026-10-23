# MKT_D_pt_br_ships: the Portuguese strings go into the release package again.
BEGIN {
    $from = q~/lang/pt_br           export-ignore
~;
    $to = q~~;
}
s/\Q$from\E/$to/;
