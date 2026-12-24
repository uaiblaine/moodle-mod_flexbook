# W237_lost_target_pasted: a pasted page keeps a target of the book it came from.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~            if ($lost) {~;
    $to = q~            if (false) {~;
}
s/\Q$from\E/$to/;
