# L48_teachers_xp_unrounded: the share of a worth is stored with the noise of the division.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~round(($share ?? 1.0) * $worth, 2)~;
    $to = q~(($share ?? 1.0) * $worth)~;
}
s/\Q$from\E/$to/;
