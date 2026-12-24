# W259_percentage_over_100: the activity form takes a percentage nobody can reach.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~$percentage < 1 || $percentage > 100~;
    $to = q~$percentage < 1~;
}
s/\Q$from\E/$to/;
