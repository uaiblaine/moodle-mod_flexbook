# ST14_interaction_form_capability_only: Every interaction form asks :edit alone.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        \mod_flexbook\local\coursestaff::require_staff($this->get_context_for_dynamic_submission(), 'mod/flexbook:edit');~;
    $to = q~        require_capability('mod/flexbook:edit', $this->get_context_for_dynamic_submission());~;
}
s/\Q$from\E/$to/;
