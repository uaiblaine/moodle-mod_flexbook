# L21_closed_page_told_too_late: a page opened over another goes before its listeners read it.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~                if (annotation?.completed && annotation.answerslogged !== false) {
                    $('#annotation-modal').remove();~;
    $to = q~                if (annotation) {
                    $('#annotation-modal').remove();~;
}
s/\Q$from\E/$to/;
