# CV_learner_examined_twice: A learner whose rows span windows is merged in each.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~if (!isset($dupes[$key]) || isset($handled[$key])) {~;
    $to = q~if (!isset($dupes[$key])) {~;
}
s/\Q$from\E/$to/;
