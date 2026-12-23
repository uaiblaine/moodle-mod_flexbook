# LR05_pass_rates_the_row_it_read: a rating pass rates each learner from the row read when it began.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from0 = q~        return $progress ?: null;~;
    $to0 = q~        return $row;~;
}
s/\Q$from0\E/$to0/;
