# PDC_nonnumeric_time_kept: A posted completion time that is not a number is stored.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~            if (!is_numeric($detail->timecompleted)) {
                unset($detail->timecompleted);
            } else if~;
    $to = q~            if (false) {
                unset($detail->timecompleted);
            } else if~;
}
s/\Q$from\E/$to/;
