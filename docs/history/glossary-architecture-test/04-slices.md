# Slices: glossary and architecture test

Build order. Every slice ends in a working, testable state and a feedback
moment. Two slices: this feature is small, and its two halves share no code.

### 1. Layer rules (tracer bullet)
PHPat in the PHPStan config with `LayerRules` (both rules), `StrictTypesTest`
red on `Kernel.php`, then the `declare` fix; `DomainPurityTest` deleted. The
four plantings of Gate 3's test plan, logged. `docs/architecture.md` gets
*Layers* and PHPat in *Quality gates*; `AGENTS.md` names PHPat in the
framework-free constraint and the quality-gates line. After it, a layer
violation fails `make quality`.
- Depends on: none

### 2. Glossary and contexts
`docs/glossary.md` with the eight decisions and the other words of Gate 2;
the context map moves from the roadmap into `docs/architecture.md`
(*Contexts*), the roadmap links to it; `AGENTS.md` lists the glossary under
*Read this first*. At the end the roadmap marks phase 0 item 2 done. After
it, a new session finds one meaning per word.
- Depends on: none (independent of 1: no code in common; both touch
  `docs/architecture.md` and `AGENTS.md`, in different sections)
