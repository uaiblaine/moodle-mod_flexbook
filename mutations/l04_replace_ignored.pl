# L04_replace_ignored: a grader's replacing retake keeps the teacher's XP.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~                if (!$replace && $overriddenxp !== null) {
~;
    $to = q~                if ($overriddenxp !== null) {
~;
}
s/\Q$from\E/$to/;
