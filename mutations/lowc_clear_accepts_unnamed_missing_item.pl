# LOWC_clear_accepts_unnamed_missing_item: a staff clear accepts any id that has no row.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        if (!in_array((string) $itemid, $named, true)) {~;
    $to = q~        if (false) {~;
}
s/\Q$from\E/$to/;
