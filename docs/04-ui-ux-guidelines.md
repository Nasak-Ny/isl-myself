# ISL MYself UI/UX guidelines

Build modern, minimal, practical, consistent, responsive, and accessible interfaces. Use the existing branding, typography, colors, neutral surfaces, and Flux components as the visual foundation. Read and apply these standards before changing user-facing functionality.

## Design principles

- Start with the user's workflow. Put frequent actions within reach, remove repetitive steps, and make the primary action clear.
- Establish a readable hierarchy and reveal optional or advanced information when it becomes relevant. Use patterns the user already knows from other modules.
- Add visual elements when they improve usability. Keep decoration, gradients, and animation restrained.

## Visual consistency

- Use the existing theme tokens, Flux controls, and shared Blade components. Follow established typography, spacing, borders, corner radii, and icon styles.
- Reserve semantic colors for genuine states and actions. Check text, controls, and focus contrast in light and dark modes.

## Forms

- Align related inputs in responsive grid rows and stack them when space is limited. Place helper text below inputs when it would otherwise break alignment. Keep optional indicators inline with labels.
- Use clear labels and appropriate input types. Show only applicable fields. Distinguish an unspecified value from zero.
- Show contextual validation and keep entered values when validation fails. Persist form changes through explicit Save or confirmation actions.

## Modal dialogs

- Use a modal for short, focused creation or editing. Give complex workflows a dedicated page. Keep the record or parent context visible.
- Use the shared Flux backdrop with 45% black in light mode, 70% in dark mode, and 3 px of blur. Keep the existing theme-aware outline, shadow, and radius.
- Size the dialog to its content and allow long bodies to scroll. Preserve focus trapping and restoration. Prefer an in-dialog state for confirmation to avoid nested modals.

## Unsaved changes

- Compare current editable values, including deferred inputs, with the normalized baseline captured when the form opened. Exclude read-only state such as filters, pagination, and browsing steps.
- Prompt when closing would discard meaningful changes. Use the styled in-dialog confirmation for application-controlled actions. Reserve native warnings for browser-controlled navigation.
- Keep the draft when the user continues editing. Clear it after a successful save.

## Search, filters, and sorting

- Update read-only results reactively. Debounce search by 400 ms, apply select filters on selection, and apply native date filters on change.
- Validate effective filters before querying. For incomplete or invalid combinations, retain and label the last valid results. Reset pagination when effective filters change.
- Preserve focus and any form draft. Offer Clear or Reset when it helps users recover. Use Search or Apply controls only where a workflow has a specific need for explicit submission.

## Reordering

- Provide drag handles for naturally ordered, user-editable collections and use Livewire 4 sorting when it fits. Keep handles away from other interactive controls, with room for touch.
- Persist a completed drop as one explicit reorder. Show the destination and saving state, guard against conflicting requests, and reconcile the visible order after failure.
- Provide keyboard-accessible ordering alternatives in the item's actions menu. Preserve stable IDs, ownership, and revision checks on every mutation.

## Actions and confirmations

- Keep the primary and frequent actions visible. Group secondary actions in an accessible overflow menu when it makes the interface easier to scan.
- Give actions descriptive labels, including accessible names for icon-only buttons.
- Require confirmation for destructive or significant irreversible actions. Allow ordinary, low-risk interactions to complete directly.

## Loading and feedback

- Scope loading indicators to the operation. Preserve useful content and stable layout during requests, and prevent duplicate submissions.
- Clearly communicate outcomes, failures, and validation feedback. Keep transitions restrained, respect reduced motion, and avoid artificial delays.

## Lists and pagination

- Use shared pagination with bounded page sizes. Preserve the current filter and pagination conventions.
- Choose responsive tables or cards based on the content. Keep the important information easy to scan and avoid horizontal scrolling where practical.
- Use empty and no-results states that explain how to get started or adjust the current view.

## Responsive design

- Verify at 360 px and desktop widths. Allow long English and Khmer labels to wrap, keep primary actions accessible, and provide comfortable touch targets.
- Favor quick, easy-to-reach controls for gym workflows where users may interact between sets.

## Accessibility and localization

- Support English and Khmer and verify both rendered layouts. Check light, dark, and system appearance.
- Use semantic markup, meaningful labels, visible keyboard focus, and indicators that do not depend on color alone.
- Respect reduced motion and provide accessible alternatives for charts and drag-and-drop.

## Choosing an interaction

Identify the user's goal and most frequent action. Remove steps that do not help that goal. Choose a modal, dedicated page, or inline interaction based on the task's length and context. Reuse shared components where they fit. Check whether the workflow works on mobile, during loading, with empty data, and after an error. The interface should remain understandable without decoration.

## Required acceptance checklist

Apply this checklist to every user-facing feature. Mark inapplicable items as such. Resolve obvious usability problems within the approved scope before closeout. Follow the [verification depth in the engineering guidelines](engineering-guidelines.md#verification-depth) and summarize the checks performed and any limitations. Smoke-test new workflows and changed interactions. Use phase closeouts and high-risk changes for broader integration, locale, and appearance checks.

- [ ] The interaction fits the workflow and prioritizes common actions.
- [ ] The existing theme and shared components are used consistently.
- [ ] Form fields align, use appropriate inputs, and preserve values after validation.
- [ ] Read-only filtering updates reactively.
- [ ] Modal usage fits the operation and preserves focus and scroll behavior.
- [ ] Meaningful drafts are protected and successful saves clear dirty state.
- [ ] Paginated lists use the shared presentation.
- [ ] Loading, empty, error, and success states convey useful feedback.
- [ ] The layout and touch targets work at 360 px and desktop widths.
- [ ] Keyboard interactions and focus indicators work, including reordering alternatives.
- [ ] English and Khmer layouts support the same workflow.
- [ ] Light, dark, system, and reduced-motion preferences work.
- [ ] Authorization, concurrency, and data integrity are preserved.
