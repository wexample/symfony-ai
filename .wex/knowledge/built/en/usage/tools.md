# What an application offers to an agent

An agent talking to the user from a chat of the page acts through two kinds of tools: the page's own, run in the browser (symfony-loader, *What an agent may do in a page*), and the server's, run here as the user. The agent is given both, declared to its model as functions — the page sends its own with each message and each answer, `AgentToolCatalogService::forModel($pageTools)` adds the server's —, and the application decides what is in it.

## Tools of the server

A service implementing `AgentBackToolInterface` is a tool: a name, unique across the page's tools and the server's; an english description and a JSON schema, as the page's contracts; annotations (`readOnlyHint`, `destructiveHint`); `execute(array $arguments)`, whose return is what the agent reads, an exception its error. The bundle tags it, nothing else to declare.

A tool says how to read what it answers the same way it says what it is for, and no scenario does it in its place: implementing `NotedAgentBackToolInterface`, it gives its notices by what the answer holds (`getAnswerNotices()`: a key, or a key and its value as JSON — `entries`, `entries=[]`). The description is told before the call, with the tool's definition; a notice after, beside the answer that calls for it (`usage`, `AgentBackToolsService::usage()`), as for the page's tools (symfony-loader, *A tool's notice*). `read_knowledge` says so how its lists read.

- `whoami`: who the user is — account, roles, language.
- `list_pages`: the pages offered to agents that the user may open, each with what it is for. A page is offered with `#[AgentRoute]` on its controller, on the method or on the class for all its pages, and says what it is for with `#[RouteDescription('…')]` (symfony-helpers). An unmarked page is never listed, however open; a marked one without a description is left out, and the log says so. Then `RouteAccessService` (the design system's) keeps the pages the firewall lets this user through.

`ai:agent-tools` lists the tools of the server; `--run=list_pages --arguments='{"query":"model"}' --user=…` runs one as an account.

## The interception

The page never hears of the server's tools. An agent's call reaches the application before the page — a callback, a worker saving it —, and the application asks `AgentBackToolsService`:

- `handles($call)`: a call to a tool of the server, by its name — or any call, the page's tools being off. The application marks it (`markAnsweredHere()`, `runBy: 'back'`) before publishing it, so the chat shows it and does not run it; then `answer($call, $owner)` runs it as the conversation's owner, the user's token in place while it runs, and the application sends the answer to the engine as it sends the page's.

Two applications do it today, each where its messages pass: `symfony-ai-conversation` (`AgentBackToolListener`, on the tool messages any engine writes) and the Syrtis manager (`AgentBackToolRelay`, in the worker publishing saved messages).

## One turn, one sending

An agent may call several tools at once, and their answers arrive one by one. Each sent alone would open a turn of its own, and the conversation would go on as several agents, each seeing one answer. `AgentTurnCollector::collect($turn, $callIds, $callId, $answer, $with, $send)` keeps an answer until every call of its turn has one, then hands them all, in the order of the calls, to `$send` — once, whatever answers a call twice. The application names the turn and lists its calls; what waits, and the lock taken to add to it, live under the project's `var/`, which the server and its workers share.

## What the application lets the agents use

```yaml
wexample_symfony_ai:
    agent_tools:
        front: true           # the page's tools
        back: true            # the server's tools, and the interception
        disabled: [navigate]  # tools off by name, whichever side runs them
```

- `disabled` takes a tool out of what the agent is given and refuses its calls, on the page — the layout's render data carries the list, `agentTools`, through `LayoutAgentToolsProvider` — and on the server alike.
- `back: false` leaves every call to the page: nothing is intercepted, the server's tools are not given.
- `front: false` leaves every call to the server: the agent is given the server's tools alone, the page only showing the calls.
