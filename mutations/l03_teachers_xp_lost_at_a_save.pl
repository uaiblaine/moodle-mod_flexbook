# L03_teachers_xp_lost_at_a_save: the learner's next save puts their own XP back.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~                if (!$replace && $overriddenxp !== null) {
~;
    $to = q~                if (false) {
~;
}
s/\Q$from\E/$to/;
