# L06_failed_retake_keeps_teachers_xp: a failed graded retake keeps the teacher's XP.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~                    && ($ownunmark || in_array($completioninputs['tracking'][$toggledid], ['manual', 'view'], true))
~;
    $to = q~~;
}
s/\Q$from\E/$to/;
