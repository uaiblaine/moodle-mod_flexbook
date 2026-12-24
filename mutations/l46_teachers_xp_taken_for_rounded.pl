# L46_teachers_xp_taken_for_rounded: the sum takes a teacher's XP for XP an old quiz rounded.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~if (!empty($detail->xpOverridden)) {~;
    $to = q~if (false) {~;
}
s/\Q$from\E/$to/;
