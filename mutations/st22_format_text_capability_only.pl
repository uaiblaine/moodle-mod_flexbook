# ST22_format_text_capability_only: The format-text fragment runs filters in a course on :manage alone.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        \mod_flexbook\local\coursestaff::require_staff($context, 'mod/flexbook:manage');
    } else {~;
    $to = q~        require_capability('mod/flexbook:manage', $context);
    } else {~;
}
s/\Q$from\E/$to/;
