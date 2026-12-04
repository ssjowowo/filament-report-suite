<?php

namespace Ssjowowo\FilamentReportSuite\Expressions;

enum TokenType
{
    case Number;
    case String;
    case Field;
    case Identifier;
    case Operator;
    case OpenParenthesis;
    case CloseParenthesis;
    case Comma;
    case End;
}
