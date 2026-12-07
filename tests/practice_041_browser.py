from playwright.sync_api import sync_playwright, expect
from pathlib import Path
import re, json, sys

BASE=Path(__file__).resolve().parent.parent
TEXT="I'm a bit shy. Of course I like cake. I am worried about the exam."
TOKENS=[]
for i,m in enumerate(re.finditer(r"[A-Za-z]+(?:'[A-Za-z]+)?", TEXT)):
    start=m.start(); word=m.group()
    # Same structure as PHP sentence index.
    sentence=0 if start<TEXT.index('Of course') else (1 if start<TEXT.index('I am worried') else 2)
    TOKENS.append(dict(id=i,start=start,end=m.end(),word=word,sentence=sentence))

def expr(word):
    names=word.split(); lower=[t['word'].lower() for t in TOKENS]
    for i in range(len(lower)-len(names)+1):
        if lower[i:i+len(names)]==names: return {'start':i,'end':i+len(names)-1,'surface':word}
    raise Exception(word)

manifest={'cmid':17,'text':TEXT,'tokens':TOKENS,'sentences':[
    "I'm a bit shy.", 'Of course I like cake.', 'I am worried about the exam.'
], 'expressions':[expr('a bit'),expr('of course')], 'sourcehash':'abc123', 'cefr':'A2','accent':'en-GB','canmanage':False}
strings={
    'readerhint':'Натисни дума, за да видиш значението ѝ.', 'manage':'Настройки',
    'wordnavigation':'Word navigation', 'close':'Затвори', 'loading':'Зареждане…',
    'example':'ПРИМЕР', 'lemma':'Основна форма', 'listen':'Чуй произношението',
    'audionotready':'Няма звук', 'lookupfailed':'Грешка', 'notprepared':'Не е готово',
    'pending':'В обработка', 'retry':'Опитай пак', 'audioplayfailed':'Аудиото не тръгна.',
    'savedwords':'Трудни думи', 'nosavedwords':'Няма думи', 'saveword':'Отбележи за учене',
    'saved':'Отбелязана', 'removefavourite':'Премахни',
    'practicestart':'Преговаряй всички', 'practicehelp':'Натисни дума, за да я упражниш.',
    'practiceword':'Упражни', 'practiceheading':'Спомни си думата', 'practiceposition':'Дума',
    'practicemeaning':'ЗНАЧЕНИЕ', 'practiceexample':'ДОВЪРШИ ИЗРЕЧЕНИЕТО',
    'practiceinput':'Напиши думата или израза на английски', 'practicecheck':'Провери',
    'practicehint':'Подсказка', 'practicereveal':'Покажи отговора',
    'practicehinttext':'Първи букви:', 'practicecorrect':'Браво! Позна отговора.',
    'practicesolution':'Ето верния отговор. Опитай пак.', 'practicetry':'Опитай отново.',
    'practiceagain':'Опитай пак', 'practicenext':'Следваща дума',
    'practicemastered':'Вече я знам', 'practicemissing':'Думата липсва от историята.'
}

bootstrap="""
({manifest,strings})=>{
  window.M={cfg:{wwwroot:'https://moodle.invalid'}};
  window.calls=[];window.favourites=['shy','of course'];
  window.storyPaused=false;window.storyPlays=0;window.storyPauses=0;
  const story=document.querySelector('#story');
  Object.defineProperty(story,'paused',{configurable:true,get(){return window.storyPaused}});
  story.play=()=>{window.storyPaused=false;window.storyPlays++;return Promise.resolve()};
  story.pause=()=>{window.storyPaused=true;window.storyPauses++};
  window.MockAudio=window.Audio;
  window.Audio=function(url){window.wordAudioUrl=url;return {paused:true,pause(){this.paused=true},play(){this.paused=false;window.wordAudioPlays=(window.wordAudioPlays||0)+1;return Promise.resolve()}}};
  window.define=(deps,factory)=>{
    const ajax={call(requests){return requests.map(async({methodname,args})=>{
      window.calls.push({methodname,args});
      await new Promise(resolve=>setTimeout(resolve,5));
      if(methodname==='local_cubereader_manifest')return {payload:JSON.stringify(manifest)};
      if(methodname==='local_cubereader_favourites'){
        if(args.action==='add'&&!window.favourites.includes(args.surface))window.favourites.unshift(args.surface);
        if(args.action==='remove')window.favourites=window.favourites.filter(x=>x!==args.surface);
        return {payload:JSON.stringify(window.favourites)};
      }
      if(methodname==='local_cubereader_lookup'){
        const first=manifest.tokens[args.start],last=manifest.tokens[args.end];
        const surface=Array.from(manifest.text).slice(first.start,last.end).join('');
        const v=surface.toLowerCase();
        const cards={shy:['срамежлив','I feel shy in class.','Притеснявам се в час.'],
          'of course':['разбира се','Of course I like cake.','Разбира се, че обичам торта.'],
          worried:['притеснен','I am worried about the exam.','Притеснявам се за изпита.']};
        const info=cards[v]||['значение',surface+' example.','Пример.'];
        return {status:'ready',requestid:args.requestid,payload:JSON.stringify({
          surface,ipa:'/test/',translation_bg:info[0],example_en:info[1],example_bg:info[2],
          lemma:surface,note_bg:'',audio_url:'https://moodle.invalid/audio.wav'
        })};
      }
      throw new Error('Unknown AJAX method '+methodname);
    });}};
    window.Reader=factory(ajax);
  };
  window.testStrings=strings;
}
"""

def test_mode(page,mode):
    errors=[]
    page.on('pageerror',lambda err: errors.append(str(err)))
    html='<main id="region-main"><audio id="story"></audio><div class="cube-reader"><p> '+TEXT+' </p></div></main>'
    page.set_content(html)
    page.add_style_tag(content=(BASE/'styles.css').read_text())
    page.evaluate(bootstrap, {'manifest':manifest,'strings':strings})
    page.add_script_tag(content=(BASE / ('amd/'+mode+'/reader_runtime_030'+ ('.js' if mode=='src' else '.min.js'))).read_text())
    page.evaluate('async()=>{await Reader.init(17,window.testStrings)}')
    expect(page.locator('.cr-saved-toggle')).to_have_text('☆ Трудни думи (2)')
    # Server canonical expressions apply as a single target.
    assert page.locator('.cr-expression[data-cr-expression="of course"]').count()==2
    page.locator('.cr-saved-toggle').click()
    expect(page.locator('.cr-saved-list')).to_be_visible()
    assert page.locator('.cr-saved-word').count()==2
    assert page.locator('.cr-saved-word').first.inner_text()=='shy'
    page.locator('.cr-saved-word').first.click()
    expect(page.locator('.cr-practice-form')).to_be_visible()
    assert page.locator('.cr-practice-meaning .cr-translation').inner_text()=='срамежлив'
    assert page.locator('.cr-practice-gap').inner_text()=='I feel ______ in class.'
    assert page.locator('.cr-practice-answer').is_hidden()  # recall first
    assert page.evaluate('window.storyPaused')==True
    assert page.evaluate('window.storyPauses')>=1
    # wrong answer twice shows the solution, but cannot mark as mastered
    page.locator('.cr-practice-input').fill('sky')
    page.locator('.cr-practice-check').click()
    expect(page.locator('.cr-practice-clue')).to_be_visible()
    expect(page.locator('.cr-practice-solution')).to_be_hidden()
    page.locator('.cr-practice-input').fill('shirt')
    page.locator('.cr-practice-check').click()
    expect(page.locator('.cr-practice-answer')).to_be_visible()
    assert page.locator('.cr-practice-mastered').is_hidden()
    # retry success, case insensitive, includes audio button
    page.locator('.cr-practice-again').click()
    page.locator('.cr-practice-input').fill('ShY')
    page.locator('.cr-practice-check').click()
    expect(page.locator('.cr-practice-mastered')).to_be_visible()
    page.locator('.cr-practice-solution .cr-listen').click()
    assert page.evaluate('window.wordAudioPlays')==1
    page.locator('.cr-practice-mastered').click()
    expect(page.locator('.cr-saved-toggle')).to_have_text('☆ Трудни думи (1)')
    assert page.locator('.cr-popover').is_hidden()
    assert page.evaluate('window.storyPaused')==False
    assert page.evaluate('window.storyPlays')>=1
    # Phrase practice - app restores whole expression, supports whitespace.
    page.locator('.cr-saved-word').click()
    expect(page.locator('.cr-practice-gap')).to_have_text('______ ______ I like cake.')
    assert page.locator('.cr-practice-answer').is_hidden()
    page.locator('.cr-practice-input').fill('OF   COURSE')
    page.locator('.cr-practice-check').click()
    expect(page.locator('.cr-practice-answer')).to_have_text('Of course')
    page.keyboard.press('Escape')
    assert page.locator('.cr-popover').is_hidden()
    assert page.evaluate('window.storyPaused')==False
    # normal word card continues to work, and the saved panel did not duplicate itself
    page.locator('.cr-word[data-cr-unit="0"]').click()
    expect(page.locator('.cr-pin')).to_be_visible()
    assert page.locator('.cr-popover .cr-practice-form').count()==0
    assert page.locator('.cr-saved-panel').count()==1
    page.locator('.cr-popover .cr-close').click()
    # Capitalisation in the story must match a previously saved lower-case phrase.
    page.locator('.cr-expression[data-cr-expression="of course"]').first.click()
    expect(page.locator('.cr-pin')).to_have_attribute('aria-pressed', 'true')
    page.locator('.cr-pin').click()
    expect(page.locator('.cr-saved-toggle')).to_have_text('☆ Трудни думи')
    assert errors==[],errors
    print('PASS',mode,'screen',page.viewport_size,'mode', 'review, cloze, correct, replay, mastered, audio, phrase')

with sync_playwright() as p:
    browser=p.chromium.launch(executable_path='/usr/bin/chromium',headless=True,args=['--no-sandbox','--disable-dev-shm-usage'])
    for mode in ('src','build'):
        for size in ((1280,900),(390,844)):
            pg=browser.new_page(viewport={'width':size[0],'height':size[1]})
            test_mode(pg,mode)
            if size[0]==390:
                assert pg.evaluate('document.documentElement.scrollWidth <= innerWidth'),'horizontal scroll'
            pg.close()
    browser.close()
