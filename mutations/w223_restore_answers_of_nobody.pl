# W223_restore_answers_of_nobody: the answers of a user the restore cannot map are stored for nobody.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        if (!$data->userid) {
            // As above:~;
    $to = q~        if (false) {
            // As above:~;
}
s/\Q$from\E/$to/;
