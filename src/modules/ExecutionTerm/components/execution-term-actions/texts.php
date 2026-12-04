<?php
use MapasCulturais\i;

return [
    'extend title' => i::__('Prorrogar prazo do termo de execução'),
    'exempt title' => i::__('Dispensar da exigência do termo de execução'),
    'remove exemption title' => i::__('Remover dispensa do termo de execução'),
    'context unavailable' => i::__('As ações do termo de execução não estão disponíveis neste contexto.'),
    'global deadline label' => i::__('Prazo global da fase:'),
    'new deadline label' => i::__('Novo prazo individual de envio (data e hora)'),
    'selected deadline' => i::__('O prazo individual passa a ser %s, prevalecendo sobre o prazo global da fase.'),
    'no deadline hint' => i::__('Informe a data e a hora do novo prazo. Sem hora definida, vale 23:59 do dia escolhido.'),
    'deadline required' => i::__('Informe a data e a hora do novo prazo.'),
    'exempt confirmation' => i::__('Ao dispensar esta inscrição, a exigência do termo de execução deixa de se aplicar: a pendência é removida e a progressão para as fases seguintes é liberada. A ação fica registrada no histórico da inscrição.'),
    'remove exemption confirmation' => i::__('Ao remover a dispensa, a exigência do termo de execução volta a se aplicar a esta inscrição. A ação fica registrada no histórico da inscrição.'),
    'save deadline' => i::__('Salvar prazo'),
    'confirm exemption' => i::__('Sim, dispensar'),
    'confirm remove exemption' => i::__('Sim, remover dispensa'),
    'saving' => i::__('Salvando...'),
    'deadline saved' => i::__('Prazo individual salvo com sucesso.'),
    'exemption saved' => i::__('Inscrição dispensada da exigência do termo de execução.'),
    'exemption removed' => i::__('Dispensa removida. A exigência volta a se aplicar à inscrição.'),
    'save error' => i::__('Não foi possível concluir a ação. Tente novamente.'),
];
