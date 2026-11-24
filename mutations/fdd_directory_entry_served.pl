# FDD_directory_entry_served: A directory entry of a served area is sent instead of not found.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~    if (!$file || $file->is_directory()) {~;
    $to = q~    if (!$file) {~;
}
s/\Q$from\E/$to/;
