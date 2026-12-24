# L22_log_read_before_the_save: a log is read while its save is on its way.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        await this.savingLog;
~;
    $to = q~~;
}
s/\Q$from\E/$to/;
