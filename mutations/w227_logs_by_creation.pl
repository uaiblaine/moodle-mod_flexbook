# W227_logs_by_creation: the logs are read by the date they were made.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~timemodified DESC, id DESC";~;
    $to = q~timecreated DESC";~;
}
s/\Q$from\E/$to/;
