# Tools des formulaires (`#[AgentTool]`) donnés à l'agent seulement quand il en a besoin

Opened: 2026-12-08
Updated: 2026-12-08
Author: agent:main (chantier agent intégré de Syrtis)

## Contexte

Chaque formulaire marqué `#[AgentTool]` devient un tool serveur (`FormAgentTool`, créé par `FormAgentToolPass`), nommé d'après sa classe (`SlotForm` → `slot_form`). Aujourd'hui, tous ces tools sont listés à l'agent à chaque tour, qu'il en ait besoin ou non. Un seul existe (`slot_form`, Syrtis), mais leur nombre grandira avec chaque formulaire marqué, et chaque définition pèse dans chaque appel au modèle.

Le 2026-12-08, `slot_form` a été retiré de la liste de l'agent 2.5 de Syrtis (filtre du bloc tools du scénario), en attendant ce ticket.

## Trois pistes, à combiner

1. **Le formulaire affiché déclare son tool.** Un formulaire rendu sur la page dit à quel formulaire serveur il correspond. La page ajoute ce nom aux tools qu'elle envoie (comme elle nomme déjà ses propres tools, `list()` de `AgentToolsService`) : le tool n'est listé que quand l'utilisateur a ce formulaire sous les yeux. Aucun appel en plus, aucune décision de l'agent. Le serveur reste seul à dire ce qu'est le tool : un nom envoyé par la page qui ne correspond à aucun `#[AgentTool]` est refusé, et les droits restent vérifiés au moment de l'appel.
2. **Un tool de recherche de formulaires** (`find_form`, ou par entité) : pour l'agent qui doit agir sur quelque chose qui n'est pas à l'écran. Il renvoie les formulaires correspondants, que l'agent peut ensuite appeler.
3. **Les formulaires d'une entité** : pour un type d'entité, la liste de ses formulaires (créer, modifier…), utile avec la recherche serveur (« trouve le scénario X et renomme-le »).

## Points à garder en tête

- Un tool n'est appelable que si sa définition complète est dans la requête au modèle : une piste qui le découvre en cours de tour coûte un aller-retour avant le premier appel.
- Les trousseaux de tools (feuille de route Syrtis, `master/.wex/journal/todo/e0bed56a6c91.md`) : les essentiels toujours listés, les formulaires groupés par domaine, ouverts selon la page.

## Critère de fini

Sur la page d'un scénario, `slot_form` est dans la liste de l'agent quand l'éditeur de slot est affiché, et absent ailleurs.
