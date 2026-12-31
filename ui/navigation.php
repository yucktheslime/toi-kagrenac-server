<?php
// One visible category per task. Every existing editor stays reachable as a tab.
return [
    'home'=>['label'=>'Overview','icon'=>'◇','href'=>'index.php','groups'=>[
        'Overview'=>['index'=>['Overview','index.php']],
    ]],
    'people'=>['label'=>'NPC directory','icon'=>'▣','href'=>'npc_bios.php','groups'=>[
        'Villagers'=>['npc_bios'=>['NPC directory & lore','npc_bios.php']],
    ]],
    'voices'=>['label'=>'Voice & speech','icon'=>'♪','href'=>'bulk_manage.php?kind=assignments','groups'=>[
        'Voice & speech'=>[
            'manage_voices'=>['NPC assignments','bulk_manage.php?kind=assignments'],
            'voice_library'=>['Voice library','bulk_manage.php?kind=samples'],
            'npc_voices'=>['Edit & upload','npc_voices.php'],
            'voice'=>['Providers & pools','voice.php'],
        ],
    ]],
    'profiles'=>['label'=>'Profiles','icon'=>'▤','href'=>'bulk_manage.php?kind=profiles','groups'=>[
        'Character profiles'=>[
            'manage_profiles'=>['Manage profiles','bulk_manage.php?kind=profiles'],
            'profiles'=>['Profile editor','profiles.php'],
        ],
    ]],
    'roleplay'=>['label'=>'Conversations','icon'=>'☷','href'=>'conversation.php','groups'=>[
        'Dialogue'=>['conversation'=>['Test conversation','conversation.php'],'history'=>['History','history.php'],'checkpoints'=>['Checkpoints','checkpoints.php']],
    ]],
    'memory'=>['label'=>'Memory','icon'=>'▧','href'=>'memory.php','groups'=>[
        'Memory'=>['memory'=>['Memory journal','memory.php'],'memory_settings'=>['Memory settings','memory_settings.php'],'minime'=>['Minime & TXT2VEC','minime.php']],
    ]],
    'configuration'=>['label'=>'AI & providers','icon'=>'⚙','href'=>'settings.php','groups'=>[
        'AI & providers'=>['settings'=>['Server settings','settings.php'],'llm'=>['LLM','llm.php'],'decision'=>['NPC selection','decision_settings.php'],'plugins'=>['Advanced plugins','plugins.php']],
    ]],
    'security'=>['label'=>'Security','icon'=>'▣','href'=>'api_keys.php','groups'=>[
        'Security & recovery'=>['api_keys'=>['API keys','api_keys.php'],'backups'=>['Backups','backups.php']],
    ]],
    'control'=>['label'=>'Diagnostics','icon'=>'≡','href'=>'diagnostics.php','groups'=>[
        'Diagnostics'=>['diagnostics'=>['Diagnostics','diagnostics.php'],'logs'=>['Logs','logs.php'],'connector_calls'=>['Connector calls','connector_calls.php']],
        'Developer examples'=>['examples/index'=>['Examples','examples/index.php'],'examples/blank'=>['Blank','examples/blank.php'],'examples/form'=>['Form','examples/form.php'],'examples/table'=>['Table','examples/table.php']],
    ]],
];
