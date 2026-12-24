# L47_raised_worth_raises_teachers_xp: a raised worth raises the XP a teacher gave.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~return min($xp, round(($share~;
    $to = q~return max(0.0, round(($share~;
}
s/\Q$from\E/$to/;
