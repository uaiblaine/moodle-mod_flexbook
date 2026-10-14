# AA_form_requires_addinstance: The interaction form asks for :addinstance again.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~require_capability('mod/flexbook:edit', $this->get_context_for_dynamic_submission());~;
    $to = q~require_capability('mod/flexbook:addinstance', $this->get_context_for_dynamic_submission());~;
}
s/\Q$from\E/$to/;
