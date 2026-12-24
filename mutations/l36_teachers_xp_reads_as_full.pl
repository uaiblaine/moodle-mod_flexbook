# L36_teachers_xp_reads_as_full: a teacher's partial XP reads as all of a lowered worth.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~round(($share ?? 1.0) * $worth, 2)~;
    $to = q~round($worth, 2)~;
}
s/\Q$from\E/$to/;
