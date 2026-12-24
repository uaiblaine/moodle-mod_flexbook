# L32_reset_reads_an_empty_box: a reset reads a box that was not submitted.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~    if (!empty($data->reset_gradebook_grades)) {~;
    $to = q~    if ($data->reset_gradebook_grades) {~;
}
s/\Q$from\E/$to/;
