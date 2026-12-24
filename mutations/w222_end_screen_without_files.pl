# W222_end_screen_without_files: the course's end screen is offered over an empty draft.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~                        context_course::instance($courseid)->id,~;
    $to = q~                        null,~;
}
s/\Q$from\E/$to/;
