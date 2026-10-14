# CW_no_checkpoint: The walk stores no cursor after its windows.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~                ($sweep->options['checkpoint'])($cursor, $summary['retry']);
~;
    $to = q~~;
}
s/\Q$from\E/$to/;
