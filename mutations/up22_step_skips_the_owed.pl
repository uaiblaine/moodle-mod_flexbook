# UP22_step_skips_the_owed: the step drops the retry list without queueing what it owed.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        flexbook_queue_owed_progress();
~;
    $to = q~~;
}
s/\Q$from\E/$to/;
