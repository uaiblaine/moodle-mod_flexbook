# AA_form_requires_addinstance: The interaction form asks for :addinstance again.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~require_staff($this->get_context_for_dynamic_submission(), 'mod/flexbook:edit');~;
    $to = q~require_staff($this->get_context_for_dynamic_submission(), 'mod/flexbook:addinstance');~;
}
s/\Q$from\E/$to/;
