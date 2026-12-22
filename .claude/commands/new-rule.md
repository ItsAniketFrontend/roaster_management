---
description: Add or change a roster rule in app/Rostering, with tests and docs
argument-hint: "[rule, e.g. warn when someone works more than 6 days in a row]"
---

Add or change this roster rule: $ARGUMENTS

1. Read BUSINESS_RULES.md and the existing code in app/Rostering. Check the rule doesn't already exist in another form.
2. Propose: the issue code (UPPER_SNAKE_CASE), severity (block or warn; see DECISIONS.md entry 8 — warn unless the situation is impossible), the exact condition, and the message text with an example. Ask for confirmation if the rule's meaning is unclear.
3. Implement it only in app/Rostering (ShiftValidator, CoverageCalculator or a new class there). Add the code to the IssueCode enum.
4. Unit tests in tests/Unit/Rostering: the rule met, the rule broken, and edge cases (overnight shift, week boundary, other branch, different time zone, closed day, duty instead of timed shift).
5. Make sure the rule's queries stay bounded and indexed (SCALABILITY.md), since it runs on every shift save.
6. Show the issue in the roster UI through the existing issue list; no rule logic in React.
7. Add the rule to the table in BUSINESS_RULES.md.
8. Run /check.
