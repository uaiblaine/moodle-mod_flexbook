# SKC_dialogue_name_markup: The learner's name is markup in the confirmation and the toast.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~escapeHtml(rowData.fullname)~;
    $to = q~rowData.fullname~;
}
s/\Q$from\E/$to/;
