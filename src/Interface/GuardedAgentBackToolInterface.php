<?php

namespace Wexample\SymfonyAi\Interface;

/**
 * A tool of the server offered only to whom may use it: the agent is given
 * it when the user it talks to may run it, never told of it otherwise.
 * Asked as the user, when the tools are listed.
 */
interface GuardedAgentBackToolInterface extends AgentBackToolInterface
{
    public function isAllowed(): bool;
}
