# L05_unmark_drops_teachers_xp: the learner's un-mark drops the teacher's XP.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~                    $tombstone['overriddenXp'] = $overriddenxp;
~;
    $to = q~                    $tombstone['deleted'] = true;
~;
}
s/\Q$from\E/$to/;
