# W212_nothing_settled: a grade a save overtook is left as it was written.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~    if (!$changed) {~;
    $to = q~    if (true) {~;
}
s/\Q$from\E/$to/;
