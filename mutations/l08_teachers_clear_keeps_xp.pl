# L08_teachers_clear_keeps_xp: a teacher's clear keeps the XP they set.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~$overriddenxp = $keepoverride ? self::xp_set_by_teacher($decoded, $itemmax) : null;~;
    $to = q~$overriddenxp = self::xp_set_by_teacher($decoded, $itemmax);~;
}
s/\Q$from\E/$to/;
