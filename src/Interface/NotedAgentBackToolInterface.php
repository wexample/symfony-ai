<?php

namespace Wexample\SymfonyAi\Interface;

/**
 * A tool of the server saying how to read what it answers, beside what it is
 * for: its description is told with its definition, before it is called;
 * these notices with an answer that calls for them, after (the loader's
 * AgentToolNoticeHelper) — never ahead.
 */
interface NotedAgentBackToolInterface extends AgentBackToolInterface
{
    /**
     * By what the answer holds: a key (`entries`), or a key and its value
     * written as JSON (`entries=[]`), at any depth.
     *
     * @return array<string, string>
     */
    public function getAnswerNotices(): array;
}
