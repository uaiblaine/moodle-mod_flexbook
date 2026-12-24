# W260_default_percentage_over_100: the course defaults take a percentage nobody can reach.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~($data['completionpercentage'] ?? 0) > 100~;
    $to = q~($data['completionpercentage'] ?? 0) > 999~;
}
s/\Q$from\E/$to/;
