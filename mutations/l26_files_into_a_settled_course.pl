# L26_files_into_a_settled_course: a course that keeps its defaults gets the files of others.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        if ($this->settingswritten) {
~;
    $to = q~        if (true) {
~;
}
s/\Q$from\E/$to/;
