# W226_replaced_log_redated: a replaced log takes the date of the save.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~$record->timecreated = $existingrecord->timecreated;~;
    $to = q~$record->timecreated = time();~;
}
s/\Q$from\E/$to/;
