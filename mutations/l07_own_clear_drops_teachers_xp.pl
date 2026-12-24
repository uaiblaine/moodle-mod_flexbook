# L07_own_clear_drops_teachers_xp: the learner's own clear drops the teacher's XP.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~            $keepoverride = (int) $USER->id === $userid && !~;
    $to = q~            $keepoverride = false && !~;
}
s/\Q$from\E/$to/;
